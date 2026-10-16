import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Talks to the HID DigitalPersona local agent (installed with the
 * "HID Authentication Device Client" / "DigitalPersona Lite Client") through
 * the DigitalPersona WebSdk. A browser cannot read a USB fingerprint reader
 * directly, so that agent must be running on the PC.
 *
 * Why this file is built the way it is:
 * The agent lets only ONE scanning session use the reader at a time. If every
 * screen opens its own connection (and closes the old one without waiting), the
 * new screen starts scanning while the old session still holds the reader, and
 * the first scans fail until you retry. So:
 *   - one shared connection is used by every screen (it is never re-created
 *     unless the agent stops answering),
 *   - start / stop / reconnect run one after another through a queue,
 *   - starting a scan always releases the reader first and retries by itself,
 *   - a lost connection is recovered automatically before an error is shown.
 */

const WEBSDK_URL = 'https://unpkg.com/@digitalpersona/websdk@v1';
const FINGERPRINT_URL = 'https://unpkg.com/@digitalpersona/fingerprint@v1';
const DETECT_TIMEOUT_MS = 5000;
const DETECT_ATTEMPTS = 3;
const START_TIMEOUT_MS = 4000;
const START_ATTEMPTS = 5;
const STOP_TIMEOUT_MS = 2000;
const AUTO_RECOVER_LIMIT = 3;
// A scan is only used when the reader says its quality is Good
const GOOD_QUALITY = 'Good';
// The reader reports quality just before or just after the image: pair them within this time
const QUALITY_WINDOW_MS = 1500;
const QUALITY_WAIT_MS = 400;

// What to tell the person when the reader says the scan was poor
const QUALITY_HELP: Record<string, string> = {
  NoImage: 'No finger detected. Place your finger on the reader.',
  TooLight: 'Finger too light. Press a little firmer.',
  PressureTooLight: 'Finger too light. Press a little firmer.',
  TooDark: 'Pressing too hard. Ease off a little.',
  PressureTooHard: 'Pressing too hard. Ease off a little.',
  WetFingerprint: 'Finger is too wet. Dry it and try again.',
  LowContrast: 'Scan is faint. Press firmly and keep still.',
  NotEnoughFeatures: 'Scan is not clear. Cover the whole sensor with your finger.',
  NotCentered: 'Center your finger on the sensor.',
  TooHigh: 'Move your finger down a little.',
  TooLow: 'Move your finger up a little.',
  TooLeft: 'Move your finger to the right a little.',
  TooRight: 'Move your finger to the left a little.',
  TooSmall: 'Cover more of the sensor with your finger.',
  TooShort: 'Keep your finger on the sensor a little longer.',
  TooFast: 'Too fast. Place your finger and hold it still.',
  TooSlow: 'Too slow. Place and lift your finger steadily.',
  TooSkewed: 'Place your finger flat on the sensor.',
  RotatedTooMuch: 'Place your finger straight on the sensor.',
  FakeFinger: 'The reader did not accept this finger. Try again.',
};

function qualityHelp(quality: string): string {
  return QUALITY_HELP[quality] ?? 'The scan was not clear. Place your finger again.';
}

interface DeviceEvent {
  deviceUid: string;
}
interface SamplesEvent {
  deviceUid: string;
  sampleFormat: number;
  samples: string; // JSON string: array of base64url strings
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
  | 'capturing'; // waiting for a finger

export interface Capture {
  image: string; // data URL, for showing the scan
  raw: string; // plain base64 PNG, for sending to the server
  quality: string;
  at: Date;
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

/* ------------------------------------------------------------------ */
/* Shared connection to the agent (one for the whole page)             */
/* ------------------------------------------------------------------ */

interface Listener {
  onCommunicationFailed?: () => void;
  onDeviceConnected?: (uid: string) => void;
  onDeviceDisconnected?: (uid: string) => void;
  onSample?: (raw: string) => void;
  onQuality?: (quality: string) => void;
}

class SdkError extends Error {}

const listeners = new Set<Listener>();
let apiPromise: Promise<FingerprintApi> | null = null;
let currentApi: FingerprintApi | null = null;
let acquiring = false;
// Every start / stop / reconnect waits for the one before it
let queue: Promise<unknown> = Promise.resolve();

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
          const samples = JSON.parse(e.samples) as string[];
          const raw = sdk.b64UrlTo64(samples[0]);
          emit((l) => l.onSample?.(raw));
        } catch {
          // ignore a malformed sample, the next scan will replace it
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
  }
  currentApi = null;
  apiPromise = null;
  acquiring = false;
}

/** Find the reader. Retries a few times: the agent can be slow to answer the first call. */
async function detectDevices(): Promise<string[] | null> {
  for (let i = 0; i < DETECT_ATTEMPTS; i++) {
    try {
      const api = await getApi();
      return await withTimeout(api.enumerateDevices(), DETECT_TIMEOUT_MS);
    } catch (err) {
      if (err instanceof SdkError) throw err;
      await sleep(400);
    }
  }
  return null; // the agent never answered
}

/**
 * Release the reader, then start waiting for a finger. A reader that is still
 * held by an earlier session is released and the start is retried, so one press
 * of "Start scanning" (or the kiosk auto start) is enough.
 */
function startReader(): Promise<void> {
  return enqueue(async () => {
    const api = await getApi();
    const sdk = window.Fingerprint;
    if (!sdk) throw new SdkError('sdk missing');

    let lastError: unknown;
    for (let i = 0; i < START_ATTEMPTS; i++) {
      try {
        // Always let go of the reader first, whoever was holding it
        await withTimeout(api.stopAcquisition(), STOP_TIMEOUT_MS).catch(() => undefined);
        await sleep(i === 0 ? 150 : 300 * i);
        await withTimeout(api.startAcquisition(sdk.SampleFormat.PngImage), START_TIMEOUT_MS);
        acquiring = true;
        return;
      } catch (err) {
        lastError = err;
      }
    }
    throw lastError;
  });
}

function stopReader(): Promise<void> {
  return enqueue(async () => {
    const api = currentApi;
    const wasAcquiring = acquiring;
    acquiring = false;
    if (!api || !wasAcquiring) return;
    await withTimeout(api.stopAcquisition(), STOP_TIMEOUT_MS).catch(() => undefined);
  });
}

/* ------------------------------------------------------------------ */
/* Hook                                                                */
/* ------------------------------------------------------------------ */

export function useFingerprintReader() {
  const [status, setStatus] = useState<ReaderStatus>('loading');
  const [devices, setDevices] = useState<string[]>([]);
  const [captures, setCaptures] = useState<Capture[]>([]);
  const [attempt, setAttempt] = useState(0);
  // Why the last scan was not used (poor quality), shown so the person can fix it
  const [rejection, setRejection] = useState<string | null>(null);
  // How many times the connection was recovered automatically in a row
  const autoRecoveries = useRef(0);
  // Quality and image arrive as two events; these two refs pair them up
  const recentQuality = useRef<{ value: string; at: number } | null>(null);
  const pendingSample = useRef<{ raw: string; timer: ReturnType<typeof setTimeout> } | null>(null);

  useEffect(() => {
    let cancelled = false;

    // Only a good scan is kept. A poor one is dropped with a hint, and the reader keeps waiting for the next try.
    function decide(raw: string, quality: string | null) {
      if (cancelled) return;
      if (quality !== null && quality !== GOOD_QUALITY) {
        setRejection(qualityHelp(quality));
        return;
      }
      setRejection(null);
      const next: Capture = { image: `data:image/png;base64,${raw}`, raw, quality: quality ?? GOOD_QUALITY, at: new Date() };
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
        setDevices((prev) => (prev.includes(uid) ? prev : [...prev, uid]));
        setStatus((prev) => (prev === 'capturing' ? prev : 'ready'));
      },
      onDeviceDisconnected: (uid) => {
        if (cancelled) return;
        setDevices((prev) => prev.filter((id) => id !== uid));
      },
      onSample: (raw) => {
        if (cancelled) return;

        // Quality was reported just before this image: decide now
        const q = recentQuality.current;
        recentQuality.current = null;
        if (q && Date.now() - q.at < QUALITY_WINDOW_MS) {
          decide(raw, q.value);
          return;
        }

        // Otherwise wait a moment for the quality report; if none comes, accept the image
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

        // Quality arrived after the image: decide for that image
        if (pendingSample.current) {
          clearTimeout(pendingSample.current.timer);
          const raw = pendingSample.current.raw;
          pendingSample.current = null;
          decide(raw, quality);
          return;
        }

        // Quality arrived first: remember it for the image that follows
        recentQuality.current = { value: quality, at: Date.now() };
        if (quality !== GOOD_QUALITY) setRejection(qualityHelp(quality));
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
      // Queued, so the next screen only starts after the reader was released
      void stopReader();
    };
  }, [attempt]);

  const start = useCallback(async () => {
    setCaptures([]);
    setRejection(null);
    try {
      await startReader();
      setStatus('capturing');
    } catch (err) {
      resetApi();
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

  const retry = useCallback(() => {
    resetApi();
    autoRecoveries.current = 0;
    setStatus('loading');
    setDevices([]);
    setCaptures([]);
    setRejection(null);
    setAttempt((n) => n + 1);
  }, []);

  // If the reader is unplugged while ready/capturing, report it as missing
  const effectiveStatus: ReaderStatus =
    (status === 'ready' || status === 'capturing') && devices.length === 0 ? 'no-device' : status;

  return { status: effectiveStatus, devices, captures, rejection, start, stop, retry };
}