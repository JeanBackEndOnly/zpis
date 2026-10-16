import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Talks to the HID DigitalPersona local agent (installed with the
 * "HID Authentication Device Client" / "DigitalPersona Lite Client") through
 * the DigitalPersona WebSdk. A browser cannot read a USB fingerprint reader
 * directly, so that agent must be running on the PC.
 *
 * How this file works:
 * The agent lets only ONE scanning session use the reader at a time, and it needs a
 * moment to really release the reader after a stop. So:
 *   - one shared connection is used by every screen,
 *   - start / stop / reset run one after another through a queue,
 *   - the reader is KEPT RUNNING when a scanner screen closes and is only stopped after
 *     a few idle seconds. The next screen (Check-In then Check-Out) reuses the running
 *     reader instead of stopping and starting it again,
 *   - only one start can run at a time (double clicks are ignored),
 *   - a failed start gives up quickly and resets the connection cleanly (the old
 *     connection is stopped and closed before a new one is made),
 *   - the reader's quality opinion is only a hint, except that up to 2 clearly bad scans
 *     in a row are skipped (the 3rd is always kept, so the reader never looks dead).
 */

const WEBSDK_URL = 'https://unpkg.com/@digitalpersona/websdk@v1';
const FINGERPRINT_URL = 'https://unpkg.com/@digitalpersona/fingerprint@v1';
const DETECT_TIMEOUT_MS = 8000;
const DETECT_ATTEMPTS = 3;
const START_TIMEOUT_MS = 6000;
const START_ATTEMPTS = 3;
const STOP_TIMEOUT_MS = 1500;
// Pause after a stop, so the agent can really free the reader before it is started again
const SETTLE_MS = 500;
// When no scanner screen is open, the reader is released after this time
const IDLE_STOP_MS = 4000;
const AUTO_RECOVER_LIMIT = 3;
// The reader reports quality just before or just after the image: pair them within this time
const QUALITY_WINDOW_MS = 1500;
const QUALITY_WAIT_MS = 400;
// How many clearly bad scans in a row are skipped before one is accepted anyway
const MAX_SKIPPED_BAD = 2;

// Friendly hints for the reader's quality codes
const QUALITY_HELP: Record<string, string> = {
  noimage: 'No finger detected. Place your finger on the reader.',
  toolight: 'Finger a bit light. Press a little firmer.',
  pressuretoolight: 'Finger a bit light. Press a little firmer.',
  toodark: 'Pressing hard. Ease off a little.',
  pressuretoohard: 'Pressing hard. Ease off a little.',
  wetfinger: 'Finger is wet. Dry it for a better scan.',
  wetfingerprint: 'Finger is wet. Dry it for a better scan.',
  lowcontrast: 'Scan is faint. Press firmly and keep still.',
  notenoughfeatures: 'Scan is not very clear. Cover the whole sensor with your finger.',
  notcentered: 'Center your finger on the sensor.',
  toohigh: 'Move your finger down a little.',
  toolow: 'Move your finger up a little.',
  tooleft: 'Move your finger to the right a little.',
  tooright: 'Move your finger to the left a little.',
  toosmall: 'Cover more of the sensor with your finger.',
  toofast: 'Too fast. Place your finger and hold it still.',
  tooskewed: 'Place your finger flat on the sensor.',
  rotatedtoomuch: 'Place your finger straight on the sensor.',
  fakefinger: 'The reader was not sure about this finger.',
};

// Scans with these qualities are clearly unusable: a few in a row are skipped
const BAD_QUALITY = new Set([
  'noimage',
  'toolight',
  'pressuretoolight',
  'toosmall',
  'notenoughfeatures',
  'lowcontrast',
  'toofast',
]);

function qualityKey(quality: string): string {
  return quality.replace(/[^a-z]/gi, '').toLowerCase();
}

function qualityHint(quality: string): string | null {
  if (quality.toLowerCase() === 'good') return null;
  return QUALITY_HELP[qualityKey(quality)] ?? null;
}

interface DeviceEvent {
  deviceUid: string;
}
interface SamplesEvent {
  deviceUid: string;
  sampleFormat: number;
  samples: string | unknown[]; // normally a JSON string: array of base64url strings
}
interface QualityEvent {
  deviceUid: string;
  quality: number;
}

interface FingerprintApi {
  onDeviceConnected?: (e: DeviceEvent) => void;
  onDeviceDisconnected?: (e: DeviceEvent) => void;
  onCommunicationFailed?: () => void;
  onSamplesAcquired?: (e: SamplesEvent) => void;
  onQualityReported?: (e: QualityEvent) => void;
  enumerateDevices(): Promise<string[]>;
  startAcquisition(sampleFormat: number, deviceUid?: string): Promise<void>;
  stopAcquisition(deviceUid?: string): Promise<void>;
}

interface FingerprintGlobal {
  WebApi: new () => FingerprintApi;
  SampleFormat: { PngImage: number };
  QualityCode: Record<number, string>;
  b64UrlTo64(value: string): string;
}

declare global {
  interface Window {
    Fingerprint?: FingerprintGlobal;
  }
}

export type ReaderStatus =
  | 'loading' // loading the SDK scripts / looking for the reader
  | 'sdk-error' // the SDK scripts could not be downloaded
  | 'no-agent' // the local DigitalPersona/HID agent is not running or not installed
  | 'no-device' // the agent is running but no reader was found
  | 'ready' // reader found, not capturing
  | 'starting' // the reader is being started
  | 'capturing'; // waiting for a finger

export interface Capture {
  image: string; // data URL, for showing the scan
  raw: string; // plain base64 PNG, for sending to the server
  quality: string;
  at: Date;
}

/** What the reader has reported so far: shown on screen so a problem can be located. */
export interface ReaderDiagnostics {
  images: number; // images received from the reader
  qualityReports: number; // quality reports received
  lastQuality: string | null;
  lastError: string | null;
}

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function withTimeout<T>(promise: Promise<T>, ms: number): Promise<T> {
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('timeout')), ms);
    promise.then(
      (value) => {
        clearTimeout(timer);
        resolve(value);
      },
      (err) => {
        clearTimeout(timer);
        reject(err);
      },
    );
  });
}

function loadScript(src: string): Promise<void> {
  return new Promise((resolve, reject) => {
    const existing = document.querySelector<HTMLScriptElement>(`script[src="${src}"]`);
    if (existing) {
      if (existing.dataset.loaded === 'true') return resolve();
      existing.addEventListener('load', () => resolve());
      existing.addEventListener('error', () => reject(new Error(`Could not load ${src}`)));
      return;
    }
    const script = document.createElement('script');
    script.src = src;
    script.async = false;
    script.onload = () => {
      script.dataset.loaded = 'true';
      resolve();
    };
    script.onerror = () => {
      script.remove(); // so a later Retry downloads it again
      reject(new Error(`Could not load ${src}`));
    };
    document.head.appendChild(script);
  });
}

/** Pull the plain base64 PNG out of whatever shape the agent sent the sample in. */
function extractPng(samples: string | unknown[], toBase64: (v: string) => string): string | null {
  const list: unknown = typeof samples === 'string' ? JSON.parse(samples) : samples;
  if (!Array.isArray(list) || list.length === 0) return null;

  const first: unknown = list[0];
  let encoded: unknown = first;
  if (first && typeof first === 'object') {
    const obj = first as Record<string, unknown>;
    encoded = obj.Data ?? obj.data;
  }
  if (typeof encoded !== 'string' || encoded === '') return null;

  // base64url -> base64; also tolerate a value that already is plain base64
  return toBase64(encoded);
}

/* ------------------------------------------------------------------ */
/* Shared connection to the agent (one for the whole page)             */
/* ------------------------------------------------------------------ */

interface Listener {
  onCommunicationFailed?: () => void;
  onDeviceConnected?: (uid: string) => void;
  onDeviceDisconnected?: (uid: string) => void;
  onSample?: (raw: string) => void;
  onQuality?: (quality: string) => void;
  onError?: (message: string) => void;
}

class SdkError extends Error {}

const listeners = new Set<Listener>();
let apiPromise: Promise<FingerprintApi> | null = null;
let currentApi: FingerprintApi | null = null;
let acquiring = false;
// The reader found by the last search: scanning is started on it explicitly
let readerUid: string | undefined;
// Every start / stop / reset waits for the one before it
let queue: Promise<unknown> = Promise.resolve();
// The start that is running now (a second start joins it instead of cancelling it)
let startInFlight: Promise<void> | null = null;
// How many scanner screens are open, and the timer that releases the reader when none is
let mountedCount = 0;
let idleTimer: ReturnType<typeof setTimeout> | null = null;

function enqueue<T>(task: () => Promise<T>): Promise<T> {
  const run = queue.then(task);
  queue = run.catch(() => undefined);
  return run;
}

function emit(fn: (listener: Listener) => void) {
  listeners.forEach(fn);
}

function getApi(): Promise<FingerprintApi> {
  if (!apiPromise) {
    const pending = (async () => {
      try {
        await loadScript(WEBSDK_URL);
        await loadScript(FINGERPRINT_URL);
      } catch {
        throw new SdkError('sdk download failed');
      }

      const sdk = window.Fingerprint;
      if (!sdk) throw new SdkError('sdk missing');

      const api = new sdk.WebApi();
      currentApi = api;

      api.onCommunicationFailed = () => emit((l) => l.onCommunicationFailed?.());
      api.onDeviceConnected = (e) => emit((l) => l.onDeviceConnected?.(e.deviceUid));
      api.onDeviceDisconnected = (e) => emit((l) => l.onDeviceDisconnected?.(e.deviceUid));
      api.onSamplesAcquired = (e) => {
        try {
          const raw = extractPng(e.samples, (v) => sdk.b64UrlTo64(v));
          if (raw === null) {
            emit((l) => l.onError?.('The reader sent an empty scan.'));
            return;
          }
          emit((l) => l.onSample?.(raw));
        } catch (err) {
          console.error('Fingerprint: could not read the scan from the reader', err);
          emit((l) => l.onError?.('The scan from the reader could not be read.'));
        }
      };
      api.onQualityReported = (e) => {
        const quality = sdk.QualityCode[e.quality] ?? String(e.quality);
        emit((l) => l.onQuality?.(quality));
      };

      return api;
    })();

    apiPromise = pending;
    pending.catch(() => {
      if (apiPromise === pending) apiPromise = null;
    });
  }
  return apiPromise;
}

/** Throw the shared connection away so the next call builds a fresh one. */
function resetApi() {
  const api = currentApi;
  if (api) {
    api.onCommunicationFailed = undefined;
    api.onDeviceConnected = undefined;
    api.onDeviceDisconnected = undefined;
    api.onSamplesAcquired = undefined;
    api.onQualityReported = undefined;
    // Best effort: close the old connection if this SDK version offers a way to do it
    try {
      const closable = api as unknown as { disconnect?: () => void; dispose?: () => void };
      closable.disconnect?.();
      closable.dispose?.();
    } catch {
      /* ignore */
    }
  }
  currentApi = null;
  apiPromise = null;
  acquiring = false;
  startInFlight = null;
}

/**
 * Clean reset: stop the reader on the OLD connection first, then drop that connection.
 * (Dropping it without stopping could leave the agent holding the reader.)
 */
function hardReset(): Promise<void> {
  return enqueue(async () => {
    const api = currentApi;
    if (api) {
      await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
    }
    resetApi();
    await sleep(SETTLE_MS);
  });
}

/** Find the reader. Retries a few times: the agent can be slow to answer the first call. */
async function detectDevices(): Promise<string[] | null> {
  for (let i = 0; i < DETECT_ATTEMPTS; i++) {
    try {
      const api = await getApi();
      const found = await withTimeout(api.enumerateDevices(), DETECT_TIMEOUT_MS);
      readerUid = found[0];
      return found;
    } catch (err) {
      if (err instanceof SdkError) throw err;
      await sleep(400);
    }
  }
  return null; // the agent never answered
}

/**
 * Start waiting for a finger.
 *  - fresh = false: if the reader is already running (kept alive from the previous screen) just reuse it.
 *  - fresh = true: stop it, let it settle, then start it again (used by the buttons).
 * Only one start runs at a time: a second call joins the running one.
 */
function startReader(fresh: boolean): Promise<void> {
  if (startInFlight) return startInFlight;

  const run = enqueue(async () => {
    const api = await getApi();
    const sdk = window.Fingerprint;
    if (!sdk) throw new SdkError('sdk missing');

    if (acquiring && !fresh) return; // already running

    let lastError: unknown;
    for (let i = 0; i < START_ATTEMPTS; i++) {
      try {
        // Let go of the reader first, whoever was holding it, then give the agent time to free it
        await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
        await sleep(i === 0 ? SETTLE_MS : 300 * (i + 1));
        await withTimeout(api.startAcquisition(sdk.SampleFormat.PngImage, readerUid), START_TIMEOUT_MS);
        acquiring = true;
        return;
      } catch (err) {
        lastError = err;
      }
    }
    throw lastError;
  });

  startInFlight = run;
  const clear = () => {
    if (startInFlight === run) startInFlight = null;
  };
  void run.then(clear, clear);
  return run;
}

function stopReader(): Promise<void> {
  return enqueue(async () => {
    const api = currentApi;
    const wasAcquiring = acquiring;
    acquiring = false;
    if (!api || !wasAcquiring) return;
    await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
  });
}

/** When the last scanner screen closes, release the reader after a few idle seconds. */
function scheduleIdleStop() {
  if (idleTimer) clearTimeout(idleTimer);
  idleTimer = setTimeout(() => {
    idleTimer = null;
    if (mountedCount === 0) void stopReader();
  }, IDLE_STOP_MS);
}

// Closing the tab: release the reader so the next page (or program) can use it at once
if (typeof window !== 'undefined') {
  window.addEventListener('pagehide', () => {
    if (acquiring && currentApi) {
      void currentApi.stopAcquisition(readerUid).catch(() => undefined);
    }
  });
}

/* ------------------------------------------------------------------ */
/* Hook                                                                */
/* ------------------------------------------------------------------ */

const NO_DIAGNOSTICS: ReaderDiagnostics = { images: 0, qualityReports: 0, lastQuality: null, lastError: null };

export function useFingerprintReader() {
  const [status, setStatus] = useState<ReaderStatus>('loading');
  const [devices, setDevices] = useState<string[]>([]);
  const [captures, setCaptures] = useState<Capture[]>([]);
  const [attempt, setAttempt] = useState(0);
  // A tip about the last scan (finger too light, off-centre...)
  const [hint, setHint] = useState<string | null>(null);
  const [diagnostics, setDiagnostics] = useState<ReaderDiagnostics>(NO_DIAGNOSTICS);
  // How many times the connection was recovered automatically in a row
  const autoRecoveries = useRef(0);
  // Quality and image arrive as two events; these two refs pair them up
  const recentQuality = useRef<{ value: string; at: number } | null>(null);
  const pendingSample = useRef<{ raw: string; timer: ReturnType<typeof setTimeout> } | null>(null);
  // How many clearly bad scans in a row were skipped
  const badStreak = useRef(0);

  useEffect(() => {
    let cancelled = false;

    mountedCount += 1;
    if (idleTimer) {
      clearTimeout(idleTimer);
      idleTimer = null;
    }

    // Keep the image unless it is clearly unusable (and not more than MAX_SKIPPED_BAD times in a row).
    function decide(raw: string, quality: string | null) {
      if (cancelled) return;

      if (quality !== null && BAD_QUALITY.has(qualityKey(quality)) && badStreak.current < MAX_SKIPPED_BAD) {
        badStreak.current += 1;
        setHint(qualityHint(quality));
        return;
      }
      badStreak.current = 0;

      setHint(quality === null ? null : qualityHint(quality));
      const next: Capture = { image: `data:image/png;base64,${raw}`, raw, quality: quality ?? 'Good', at: new Date() };
      setCaptures((prev) => [...prev, next]);
    }

    const listener: Listener = {
      onCommunicationFailed: () => {
        if (cancelled) return;
        // Lost the agent: rebuild the connection by itself a few times before showing an error
        resetApi();
        if (autoRecoveries.current < AUTO_RECOVER_LIMIT) {
          autoRecoveries.current += 1;
          setStatus('loading');
          setAttempt((n) => n + 1);
        } else {
          setStatus('no-agent');
        }
      },
      onDeviceConnected: (uid) => {
        if (cancelled) return;
        readerUid = readerUid ?? uid;
        setDevices((prev) => (prev.includes(uid) ? prev : [...prev, uid]));
        setStatus((prev) => (prev === 'capturing' || prev === 'starting' ? prev : 'ready'));
      },
      onDeviceDisconnected: (uid) => {
        if (cancelled) return;
        setDevices((prev) => prev.filter((id) => id !== uid));
        if (readerUid === uid) readerUid = undefined; // do not keep pointing at a reader that is gone
      },
      onSample: (raw) => {
        if (cancelled) return;
        setDiagnostics((d) => ({ ...d, images: d.images + 1, lastError: null }));

        // Quality was reported just before this image: decide now
        const q = recentQuality.current;
        recentQuality.current = null;
        if (q && Date.now() - q.at < QUALITY_WINDOW_MS) {
          decide(raw, q.value);
          return;
        }

        // Otherwise wait a moment for the quality report; if none comes, keep the image anyway
        if (pendingSample.current) {
          clearTimeout(pendingSample.current.timer);
          decide(pendingSample.current.raw, null);
        }
        const timer = setTimeout(() => {
          pendingSample.current = null;
          decide(raw, null);
        }, QUALITY_WAIT_MS);
        pendingSample.current = { raw, timer };
      },
      onQuality: (quality) => {
        if (cancelled) return;
        setDiagnostics((d) => ({ ...d, qualityReports: d.qualityReports + 1, lastQuality: quality }));

        // Quality arrived after the image: attach it to that image
        if (pendingSample.current) {
          clearTimeout(pendingSample.current.timer);
          const raw = pendingSample.current.raw;
          pendingSample.current = null;
          decide(raw, quality);
          return;
        }

        // Quality arrived first: remember it for the image that follows
        recentQuality.current = { value: quality, at: Date.now() };
        setHint(qualityHint(quality));
      },
      onError: (message) => {
        if (cancelled) return;
        setDiagnostics((d) => ({ ...d, lastError: message }));
      },
    };
    listeners.add(listener);

    async function init() {
      try {
        const found = await detectDevices();
        if (cancelled) return;

        if (found === null) {
          // The agent did not answer at all
          resetApi();
          setStatus('no-agent');
          return;
        }

        autoRecoveries.current = 0;
        setDevices(found);
        setStatus(found.length ? 'ready' : 'no-device');
      } catch {
        if (!cancelled) setStatus('sdk-error');
      }
    }

    void init();

    return () => {
      cancelled = true;
      listeners.delete(listener);
      if (pendingSample.current) clearTimeout(pendingSample.current.timer);
      pendingSample.current = null;
      recentQuality.current = null;
      // Do NOT stop the reader now: the next screen (Check-Out after Check-In) reuses it.
      // It is released after a few idle seconds if no scanner screen opens.
      mountedCount = Math.max(0, mountedCount - 1);
      if (mountedCount === 0) scheduleIdleStop();
    };
  }, [attempt]);

  /** fresh = true restarts the reader (buttons). fresh = false reuses a running reader (kiosk auto start). */
  const start = useCallback(async (fresh = false) => {
    setCaptures([]);
    setHint(null);
    setDiagnostics(NO_DIAGNOSTICS);
    badStreak.current = 0;
    recentQuality.current = null;
    if (pendingSample.current) {
      clearTimeout(pendingSample.current.timer);
      pendingSample.current = null;
    }
    setStatus('starting');
    try {
      await startReader(fresh);
      setStatus('capturing');
    } catch (err) {
      await hardReset();
      if (err instanceof SdkError) {
        setStatus('sdk-error');
      } else if (autoRecoveries.current < AUTO_RECOVER_LIMIT) {
        // Reader would not start even after retries: reconnect to the agent and look again
        autoRecoveries.current += 1;
        setStatus('loading');
        setAttempt((n) => n + 1);
      } else {
        setStatus('no-agent');
      }
    }
  }, []);

  const stop = useCallback(async () => {
    await stopReader();
    setStatus((prev) => (prev === 'capturing' ? 'ready' : prev));
  }, []);

  /** Restart the reader: stop it, close the old connection, connect again. */
  const retry = useCallback(async () => {
    autoRecoveries.current = 0;
    setStatus('loading');
    setDevices([]);
    setCaptures([]);
    setHint(null);
    setDiagnostics(NO_DIAGNOSTICS);
    await hardReset();
    setAttempt((n) => n + 1);
  }, []);

  // If the reader is unplugged while ready/starting/capturing, report it as missing
  const effectiveStatus: ReaderStatus =
    (status === 'ready' || status === 'starting' || status === 'capturing') && devices.length === 0
      ? 'no-device'
      : status;

  return { status: effectiveStatus, devices, captures, hint, diagnostics, start, stop, retry };
}