import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Talks to the HID DigitalPersona local agent (installed with the
 * "HID Authentication Device Client" / "DigitalPersona Lite Client") through
 * the DigitalPersona WebSdk. A browser cannot read a USB fingerprint reader
 * directly, so that agent must be running on the PC.
 *
 * Everything recovers BY ITSELF, nobody has to reload the page or press Retry:
 *   - one shared connection is used by every screen (Enroll, Biometric Verify, Kiosk),
 *   - start / stop / refresh / reset run one after another through a queue,
 *   - the reader is KEPT RUNNING between screens and between scans: opening a screen or
 *     retrying after a failed match does NOT stop/start the reader, so a finger is read at once,
 *   - a session that has been idle is NOT trusted (it can die without any error): a screen that opens on
 *     an idle session re-arms it first (about half a second), and a screen that just sits there has it
 *     restarted quietly after STALE_SESSION_MS of silence. The agent's own "stopped" event restarts it at once,
 *   - a light health check (does the helper still answer?) runs in the background; if it fails
 *     twice the connection is rebuilt (the reader is stopped properly first),
 *   - a failed start, a lost agent, a missing reader or a failed SDK download are retried
 *     automatically, with no limit,
 *   - the reader is restarted when it is plugged back in,
 *   - the kiosk NEVER drops a real finger scan (only a scan of an EMPTY sensor is skipped, never twice in a row);
 *     a poor scan is simply sent to the server, which answers 'not recognised' and the person scans again.
 *     Enrollment skips clearly bad scans (up to 6 in a row) so only good samples are saved.
 */

// The SDK is loaded from YOUR OWN server first (frontend/public/vendor), then from CDNs as a fallback.
const WEBSDK_URLS = [
  '/vendor/websdk.client.ui.min.js',
  'https://unpkg.com/@digitalpersona/websdk@1.1.0/dist/websdk.client.ui.min.js',
  'https://cdn.jsdelivr.net/npm/@digitalpersona/websdk@1.1.0/dist/websdk.client.ui.min.js',
];
const FINGERPRINT_URLS = [
  '/vendor/fingerprint.sdk.min.js',
  'https://unpkg.com/@digitalpersona/fingerprint@1.0.0/dist/fingerprint.sdk.min.js',
  'https://cdn.jsdelivr.net/npm/@digitalpersona/fingerprint@1.0.0/dist/fingerprint.sdk.min.js',
];
// The helper's own address. The SDK asks it for its connection details first.
const AGENT_CONNECTION_URL = 'https://127.0.0.1:52181/get_connection';
const AGENT_PROBE_TIMEOUT_MS = 3000;
const DETECT_TIMEOUT_MS = 8000;
const DETECT_ATTEMPTS = 3;
const PING_TIMEOUT_MS = 3000;
const START_TIMEOUT_MS = 6000;
const START_ATTEMPTS = 3;
const STOP_TIMEOUT_MS = 1500;
// Pause after a stop, so the agent can really free the reader before it is started again
const SETTLE_MS = 500;
// When no scanner screen is open, the reader is released after this time
const IDLE_STOP_MS = 5 * 60 * 1000;
// A reader session that has shown NO activity for this long is restarted quietly.
// (Long on purpose: every restart is a moment where a finger would be missed.)
// (2 minutes: a screen that opens already re-arms an idle session, so this is only a safety net)
const STALE_SESSION_MS = 120 * 1000;
// A screen that opens finds the reader session idle for longer than this: the session is re-armed first.
// (A session that nobody used for a while can be dead without any error, so it is not trusted.)
const REARM_IDLE_MS = 8 * 1000;
// Short pause used by the quiet restart / re-arm
const REFRESH_SETTLE_MS = 300;
// A 'stopped' event this soon after WE stopped the reader is expected, not a lost session
const OWN_STOP_GRACE_MS = 2500;
const WATCHDOG_TICK_MS = 5000;
// Light background check that the helper still answers (does not touch the reader)
const HEALTH_PING_MS = 15000;
// Automatic retry delays for the error states
const RETRY_NO_DEVICE_MS = 3000;
const RETRY_OTHER_MS = 5000;
// While the helper stays broken, retries slow down by this much each time, up to the maximum
const RETRY_BACKOFF_STEP_MS = 3000;
const RETRY_MAX_MS = 30000;
// The reader reports quality just before the image: pair them only within this short time
// (a long window let an old 'no image' / 'too light' report get attached to the NEXT real scan and drop it)
const QUALITY_WINDOW_MS = 400;
// A quality report that arrives this soon after an image was already decided belongs to THAT image: ignore it
const QUALITY_LATE_MS = 600;
// How long to wait for a quality report that comes after the image (kept short: faster reading)
const QUALITY_WAIT_MS = 100;
// How many empty-sensor scans in a row are skipped on the kiosk before one is accepted anyway
const MAX_SKIPPED_BAD = 2;
// Enrollment is stricter: a poor scan saved at enrollment hurts every later match, so more are rejected
const MAX_SKIPPED_BAD_ENROLL = 6;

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

// Enrollment: scans with these qualities are clearly unusable, a few in a row are skipped
const BAD_QUALITY = new Set([
  'noimage',
  'toolight',
  'pressuretoolight',
  'toosmall',
  'notenoughfeatures',
  'lowcontrast',
  'toofast',
]);

// Kiosk: only a scan of an EMPTY sensor is skipped. Every real finger scan (even a weak one) is sent to the
// server, so a person is never silently ignored; if it does not match they get a message and scan again.
const EMPTY_ONLY = new Set(['noimage']);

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
  onAcquisitionStopped?: (e: DeviceEvent) => void;
  onErrorOccurred?: (e: { deviceUid: string; error: number }) => void;
  /** Not in the typings, but the SDK keeps its socket here: closing it lets the agent free the reader. */
  webChannel?: { disconnect?: () => void };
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
  | 'sdk-error' // the SDK scripts could not be downloaded (retried automatically)
  | 'no-agent' // the local DigitalPersona/HID agent is not running or not installed (retried automatically)
  | 'no-device' // the agent is running but no reader was found (retried automatically)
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

export interface StartOptions {
  /** true = stop the reader and start it again; false (default) = reuse it if it is already running. */
  fresh?: boolean;
  /** true (default) = forget the scans taken so far; false = keep them (used by the automatic start). */
  clear?: boolean;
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
      script.remove(); // so the next automatic try downloads it again
      reject(new Error(`Could not load ${src}`));
    };
    document.head.appendChild(script);
  });
}

/** Is this file really there (and not the page's index.html returned for a missing file)? */
async function fileAvailable(url: string): Promise<boolean> {
  if (!url.startsWith('/')) return true; // CDN: just try it
  try {
    const res = await fetch(url, { method: 'HEAD', cache: 'no-store' });
    return res.ok && !(res.headers.get('content-type') ?? '').includes('text/html');
  } catch {
    return false;
  }
}

/** Try each address in turn and stop at the first one that loads. */
async function loadFirst(urls: string[]): Promise<void> {
  let lastError: unknown = new Error('no source');
  for (const url of urls) {
    if (!(await fileAvailable(url))) continue;
    try {
      await loadScript(url);
      return;
    } catch (err) {
      lastError = err;
    }
  }
  throw lastError;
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
  onRefreshFailed?: () => void;
  onSessionLost?: () => void;
  onDeviceConnected?: (uid: string) => void;
  onDeviceDisconnected?: (uid: string) => void;
  onSample?: (raw: string) => void;
  onQuality?: (quality: string) => void;
  onError?: (message: string) => void;
}

class SdkError extends Error {}

/** The helper software did not answer properly. `detail` is the real reason, shown on screen. */
class AgentError extends Error {
  detail: string;
  constructor(detail: string) {
    super(detail);
    this.detail = detail;
  }
}

/**
 * Ask the helper for its connection details ONCE, ourselves, before the SDK is used.
 * If the helper is broken (for example a 404), the SDK is never started, so it cannot pile up
 * connections that keep retrying in the background. Returns null when the helper answers properly.
 */
async function probeAgent(): Promise<string | null> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), AGENT_PROBE_TIMEOUT_MS);
  try {
    const res = await fetch(AGENT_CONNECTION_URL, { cache: 'no-store', signal: controller.signal });
    if (res.ok) return null;

    let reason = '';
    try {
      const body = (await res.json()) as { code?: number; message?: string };
      reason = [body.message, body.code !== undefined ? `code ${body.code}` : ''].filter(Boolean).join(', ');
    } catch {
      /* the answer had no readable body */
    }
    return `The helper answered with error ${res.status}${reason ? ` (${reason})` : ''}.`;
  } catch {
    return 'The helper did not answer (not running, blocked, or its certificate was not accepted).';
  } finally {
    clearTimeout(timer);
  }
}

/** Console trace (filter the console by "[fingerprint]") so a problem can be located after the fact. */
function trace(message: string) {
  console.debug(`[fingerprint] ${new Date().toISOString().slice(11, 23)} ${message}`);
}

const listeners = new Set<Listener>();
let apiPromise: Promise<FingerprintApi> | null = null;
let currentApi: FingerprintApi | null = null;
let acquiring = false;
// The reader found by the last search: scanning is started on it explicitly
let readerUid: string | undefined;
// Every start / stop / refresh / reset waits for the one before it
let queue: Promise<unknown> = Promise.resolve();
// The start that is running now (a second start joins it instead of cancelling it)
let startInFlight: Promise<void> | null = null;
// True while the reader session is being restarted quietly
let refreshing = false;
// Last time the reader did anything (started, sent a scan or a quality report)
let lastActivityAt = Date.now();
// When WE last asked the agent to stop the reader (its 'stopped' event is then expected)
let ownStopAt = 0;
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
        await loadFirst(WEBSDK_URLS);
        await loadFirst(FINGERPRINT_URLS);
      } catch {
        throw new SdkError('sdk download failed');
      }

      // Check the helper first. If it is broken, stop here: no SDK connection is created.
      const agentProblem = await probeAgent();
      if (agentProblem) throw new AgentError(agentProblem);

      const sdk = window.Fingerprint;
      if (!sdk) throw new SdkError('sdk missing');

      const api = new sdk.WebApi();
      currentApi = api;

      api.onCommunicationFailed = () => emit((l) => l.onCommunicationFailed?.());
      api.onDeviceConnected = (e) => emit((l) => l.onDeviceConnected?.(e.deviceUid));
      api.onDeviceDisconnected = (e) => emit((l) => l.onDeviceDisconnected?.(e.deviceUid));
      api.onSamplesAcquired = (e) => {
        lastActivityAt = Date.now();
        trace('image received');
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
        lastActivityAt = Date.now();
        const quality = sdk.QualityCode[e.quality] ?? String(e.quality);
        trace(`quality: ${quality}`);
        emit((l) => l.onQuality?.(quality));
      };
      // The agent says the reader stopped by itself (nobody here asked for it): the session is dead,
      // even though the connection still answers. Without this, the screens kept trusting a dead session.
      api.onAcquisitionStopped = () => {
        const expected = Date.now() - ownStopAt < OWN_STOP_GRACE_MS;
        trace(`agent reported: acquisition stopped (${expected ? 'expected' : 'UNEXPECTED'})`);
        if (expected || !acquiring) return;
        acquiring = false;
        emit((l) => l.onSessionLost?.());
      };
      api.onErrorOccurred = (e) => {
        const code = (Number(e.error) >>> 0).toString(16);
        trace(`agent reported error 0x${code}`);
        emit((l) => l.onError?.(`The reader reported error 0x${code}.`));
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
    api.onAcquisitionStopped = undefined;
    api.onErrorOccurred = undefined;
    // Close the old socket for real. (WebApi itself has no disconnect(); its WebChannelClient does.)
    // Without this the old connection stays open and the agent keeps the reader for it.
    try {
      api.webChannel?.disconnect?.();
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
      ownStopAt = Date.now();
      await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
    }
    resetApi();
    await sleep(SETTLE_MS);
  });
}

/**
 * Refresh button: stop the reader, drop the connection to the helper and let the next scanner screen
 * build a fresh one. Resolves when the reader has been released.
 */
export function resetFingerprintReader(): Promise<void> {
  readerUid = undefined;
  return hardReset();
}

/** Does the helper still answer on the current connection? (also refreshes the reader id) */
async function sessionAlive(): Promise<boolean> {
  const api = currentApi;
  if (!api) return false;
  try {
    const found = await withTimeout(api.enumerateDevices(), PING_TIMEOUT_MS);
    if (found.length === 0) return false;
    readerUid = found[0];
    return true;
  } catch {
    return false;
  }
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
      if (err instanceof SdkError || err instanceof AgentError) throw err;
      await sleep(400);
    }
  }
  return null; // the agent never answered
}

/**
 * Start waiting for a finger.
 *  - fresh = false: if the reader is already running (kept alive from the previous screen) just reuse it.
 *  - fresh = true: stop it, let it settle, then start it again.
 * Only one start runs at a time: a second call joins the running one.
 */
function startReader(fresh: boolean): Promise<void> {
  if (startInFlight) return startInFlight;

  const run = enqueue(async () => {
    const api = await getApi();
    const sdk = window.Fingerprint;
    if (!sdk) throw new SdkError('sdk missing');

    if (acquiring && !fresh) return; // already running: nothing to do, a finger is read at once

    // Fast path: nobody is holding the reader, so just start it (no stop, no waiting)
    if (!fresh) {
      try {
        await withTimeout(api.startAcquisition(sdk.SampleFormat.PngImage, readerUid), START_TIMEOUT_MS);
        acquiring = true;
        lastActivityAt = Date.now();
        return;
      } catch {
        /* fall through to the careful way below */
      }
    }

    let lastError: unknown;
    for (let i = 0; i < START_ATTEMPTS; i++) {
      try {
        // Let go of the reader first, whoever was holding it, then give the agent time to free it
        ownStopAt = Date.now();
        await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
        await sleep(i === 0 ? SETTLE_MS : 300 * (i + 1));
        await withTimeout(api.startAcquisition(sdk.SampleFormat.PngImage, readerUid), START_TIMEOUT_MS);
        acquiring = true;
        lastActivityAt = Date.now();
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
    ownStopAt = Date.now();
    await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
  });
}

/**
 * Stop the running session and start it again, as ONE queued step (about half a second).
 * Checks first that the agent still answers; throws if it does not, or if the reader is gone.
 */
function rearmReader(): Promise<void> {
  return enqueue(async () => {
    const api = currentApi;
    const sdk = window.Fingerprint;
    if (!api || !sdk) throw new Error('no connection');

    const found = await withTimeout(api.enumerateDevices(), PING_TIMEOUT_MS);
    if (found.length === 0) throw new Error('no reader');
    readerUid = found[0];

    ownStopAt = Date.now();
    await withTimeout(api.stopAcquisition(readerUid), STOP_TIMEOUT_MS).catch(() => undefined);
    await sleep(REFRESH_SETTLE_MS);
    await withTimeout(api.startAcquisition(sdk.SampleFormat.PngImage, readerUid), START_TIMEOUT_MS);
    acquiring = true;
    lastActivityAt = Date.now();
    trace('session re-armed');
  });
}

/**
 * Quiet restart of a reader session that has been silent for a while
 * (a session can die without any error). If anything fails the screens are told
 * so they rebuild the connection.
 */
async function refreshReader(): Promise<void> {
  if (refreshing || startInFlight || !acquiring) return;
  refreshing = true;
  try {
    await rearmReader();
  } catch {
    emit((l) => l.onRefreshFailed?.());
  } finally {
    refreshing = false;
  }
}

/** When the last scanner screen closes, release the reader after a long idle time. */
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

export interface ReaderOptions {
  /** Kiosk: skip only a scan of an empty sensor (never twice in a row), use every real finger scan. */
  acceptFirst?: boolean;
}

export function useFingerprintReader(options: ReaderOptions = {}) {
  const acceptFirstRef = useRef(options.acceptFirst === true);
  useEffect(() => {
    acceptFirstRef.current = options.acceptFirst === true;
  });

  const [status, setStatus] = useState<ReaderStatus>('loading');
  const [devices, setDevices] = useState<string[]>([]);
  const [captures, setCaptures] = useState<Capture[]>([]);
  const [attempt, setAttempt] = useState(0);
  // Counts finished look-ups, so the automatic retry timer starts again after each one even if the status did not change
  const [settled, setSettled] = useState(0);
  // The real reason when the helper software is not working (shown on screen)
  const [agentDetail, setAgentDetail] = useState<string | null>(null);
  // A tip about the last scan (finger too light, off-centre...)
  const [hint, setHint] = useState<string | null>(null);
  const [diagnostics, setDiagnostics] = useState<ReaderDiagnostics>(NO_DIAGNOSTICS);
  // How many automatic recoveries happened in a row (used to wait a little longer each time)
  const autoRecoveries = useRef(0);
  // True while a recovery is running, so repeated failure events do not start several of them
  const recovering = useRef(false);
  // Quality and image arrive as two events; these two refs pair them up
  const recentQuality = useRef<{ value: string; at: number } | null>(null);
  const pendingSample = useRef<{ raw: string; timer: ReturnType<typeof setTimeout> } | null>(null);
  // How many clearly bad scans in a row were skipped
  const badStreak = useRef(0);
  // When the last image was decided (kept or skipped): a quality report right after it belongs to it
  const lastDecisionAt = useRef(0);
  // The latest status, for the timers
  const statusRef = useRef<ReaderStatus>('loading');

  useEffect(() => {
    let cancelled = false;

    mountedCount += 1;
    if (idleTimer) {
      clearTimeout(idleTimer);
      idleTimer = null;
    }

    // Keep the image unless it is clearly unusable (and not more than the allowed skips in a row).
    function decide(raw: string, quality: string | null) {
      if (cancelled) return;
      lastDecisionAt.current = Date.now();

      const kiosk = acceptFirstRef.current;
      const skipSet = kiosk ? EMPTY_ONLY : BAD_QUALITY;
      const maxSkips = kiosk ? MAX_SKIPPED_BAD : MAX_SKIPPED_BAD_ENROLL;
      if (quality !== null && skipSet.has(qualityKey(quality)) && badStreak.current < maxSkips) {
        badStreak.current += 1;
        const tip = qualityHint(quality) ?? 'The scan was not clear.';
        setHint(kiosk ? tip : `Scan rejected, please try again. ${tip}`);
        return;
      }
      badStreak.current = 0;
      autoRecoveries.current = 0; // the reader is clearly alive

      setHint(quality === null ? null : qualityHint(quality));
      const next: Capture = { image: `data:image/png;base64,${raw}`, raw, quality: quality ?? 'Good', at: new Date() };
      setCaptures((prev) => [...prev, next]);
    }

    // Rebuild the connection by itself (agent lost, reader session failed...).
    // The reader is stopped properly on the old connection first, so the new one is never blocked by it.
    function recover() {
      if (cancelled || recovering.current) return;
      recovering.current = true;
      autoRecoveries.current += 1;
      setStatus('loading');
      void hardReset().finally(() => {
        recovering.current = false;
        if (!cancelled) setAttempt((n) => n + 1);
      });
    }

    const listener: Listener = {
      onCommunicationFailed: recover,
      onRefreshFailed: recover,
      onSessionLost: () => {
        if (cancelled) return;
        // The agent stopped the reader by itself. If a screen is waiting for a finger, start it again at once.
        if (statusRef.current === 'capturing' || statusRef.current === 'starting') {
          void startReader(true).catch(() => recover());
        }
      },
      onDeviceConnected: (uid) => {
        if (cancelled) return;
        readerUid = readerUid ?? uid;
        setDevices((prev) => (prev.includes(uid) ? prev : [...prev, uid]));
        // A reader that is capturing is left alone (no restart)
        setStatus((prev) => (prev === 'capturing' || prev === 'starting' ? prev : 'ready'));
      },
      onDeviceDisconnected: (uid) => {
        if (cancelled) return;
        setDevices((prev) => prev.filter((id) => id !== uid));
        if (readerUid === uid) readerUid = undefined; // do not keep pointing at a reader that is gone
        // The running session died with the reader: it must be started again when the reader returns
        acquiring = false;
        setStatus((prev) => (prev === 'capturing' || prev === 'starting' ? 'ready' : prev));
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

        // Quality arrived late for an image that was already decided: it must not touch the next scan
        if (Date.now() - lastDecisionAt.current < QUALITY_LATE_MS) return;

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
      // The reader is already running (previous screen, or the kiosk scanning again after a failed match).
      // A session that was used a moment ago is REUSED as it is (no stop, no restart: a finger is read at once).
      // A session that has been idle for a while is NOT trusted: it can be dead without any error, and the
      // "helper still answers" check cannot see that. It is re-armed (about half a second) before use.
      if (acquiring && currentApi && readerUid) {
        const alive = await sessionAlive();
        if (cancelled) return;

        let usable = alive;
        if (alive && Date.now() - lastActivityAt > REARM_IDLE_MS) {
          trace('screen opened on an idle session: re-arming it first');
          usable = await rearmReader().then(
            () => true,
            () => false,
          );
          if (cancelled) return;
        }

        if (usable) {
          setAgentDetail(null);
          setDevices(readerUid ? [readerUid] : []);
          setStatus('ready');
          setSettled((n) => n + 1);
          return;
        }

        // The helper does not answer: throw the dead connection away (reader stopped first) and search again below
        trace('session unusable: rebuilding the connection');
        await hardReset();
        if (cancelled) return;
      }

      try {
        // After a failure wait a little longer each time (up to 1.5 s) before looking again
        if (autoRecoveries.current > 0) {
          await sleep(Math.min(autoRecoveries.current * 600, 1500));
          if (cancelled) return;
        }

        const found = await detectDevices();
        if (cancelled) return;

        if (found === null) {
          // The agent did not answer at all: it is tried again automatically
          resetApi();
          setAgentDetail('The helper did not answer when asked for the reader.');
          setStatus('no-agent');
          return;
        }

        setAgentDetail(null);
        setDevices(found);
        setStatus(found.length ? 'ready' : 'no-device');
      } catch (err) {
        if (cancelled) return;
        if (err instanceof AgentError) {
          // The helper is there but broken: say so, and keep the message on screen while it is retried
          setAgentDetail(err.detail);
          setStatus('no-agent');
        } else {
          setStatus('sdk-error');
        }
      } finally {
        if (!cancelled) setSettled((n) => n + 1);
      }
    }

    void init();

    return () => {
      cancelled = true;
      listeners.delete(listener);
      if (pendingSample.current) clearTimeout(pendingSample.current.timer);
      pendingSample.current = null;
      recentQuality.current = null;
      // Do NOT stop the reader now: the next screen (Enroll, Verify, Check-In, Check-Out...) reuses it.
      // It is released after a long idle time if no scanner screen opens.
      mountedCount = Math.max(0, mountedCount - 1);
      if (mountedCount === 0) scheduleIdleStop();
    };
  }, [attempt]);

  // If the reader is unplugged while ready/starting/capturing, report it as missing
  const effectiveStatus: ReaderStatus =
    (status === 'ready' || status === 'starting' || status === 'capturing') && devices.length === 0
      ? 'no-device'
      : status;

  useEffect(() => {
    statusRef.current = effectiveStatus;
  });

  // Error states are retried by themselves: nobody has to press anything or reload the page
  useEffect(() => {
    if (effectiveStatus !== 'no-agent' && effectiveStatus !== 'no-device' && effectiveStatus !== 'sdk-error') return;
    // Retries get slower the longer the problem lasts, so a broken helper is not hammered
    const delay =
      effectiveStatus === 'no-device'
        ? RETRY_NO_DEVICE_MS
        : Math.min(RETRY_OTHER_MS + autoRecoveries.current * RETRY_BACKOFF_STEP_MS, RETRY_MAX_MS);
    const timer = setTimeout(() => {
      autoRecoveries.current += 1;
      setAttempt((n) => n + 1);
    }, delay);
    return () => clearTimeout(timer);
  }, [effectiveStatus, settled]);

  // Background checks:
  //  1. every few seconds: has the session been silent for STALE_SESSION_MS? then restart it quietly,
  //  2. every 15 s: does the helper still answer? (light check, the reader is not touched).
  //     Two failures in a row rebuild the connection.
  useEffect(() => {
    const tick = setInterval(() => {
      if (statusRef.current !== 'capturing') return;
      if (Date.now() - lastActivityAt < STALE_SESSION_MS) return;
      void refreshReader();
    }, WATCHDOG_TICK_MS);

    let pingFails = 0;
    const ping = setInterval(() => {
      if (statusRef.current !== 'capturing' || refreshing || startInFlight || !currentApi) return;
      const api = currentApi;
      withTimeout(api.enumerateDevices(), PING_TIMEOUT_MS).then(
        () => {
          pingFails = 0;
        },
        () => {
          pingFails += 1;
          if (pingFails >= 2) {
            pingFails = 0;
            emit((l) => l.onRefreshFailed?.());
          }
        },
      );
    }, HEALTH_PING_MS);

    // Coming back to this tab after a long time: the session may have gone stale meanwhile
    const onVisible = () => {
      if (document.visibilityState !== 'visible') return;
      if (statusRef.current !== 'capturing') return;
      if (Date.now() - lastActivityAt < STALE_SESSION_MS) return;
      void refreshReader();
    };
    document.addEventListener('visibilitychange', onVisible);

    return () => {
      clearInterval(tick);
      clearInterval(ping);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, []);

  const start = useCallback(async (options: StartOptions = {}) => {
    const { fresh = false, clear = true } = options;
    if (clear) {
      setCaptures([]);
      setHint(null);
      setDiagnostics(NO_DIAGNOSTICS);
      badStreak.current = 0;
      recentQuality.current = null;
      if (pendingSample.current) {
        clearTimeout(pendingSample.current.timer);
        pendingSample.current = null;
      }
    }
    setStatus('starting');
    try {
      await startReader(fresh);
      autoRecoveries.current = 0;
      setStatus('capturing');
    } catch (err) {
      await hardReset();
      autoRecoveries.current += 1;
      if (err instanceof SdkError) {
        setStatus('sdk-error');
      } else {
        // Reader would not start even after retries: reconnect to the agent and try again by itself
        setStatus('loading');
        setAttempt((n) => n + 1);
      }
    }
  }, []);

  const stop = useCallback(async () => {
    await stopReader();
    setStatus((prev) => (prev === 'capturing' ? 'ready' : prev));
  }, []);

  /** Manual full restart. Not needed any more (everything recovers by itself) but kept for completeness. */
  const retry = useCallback(async () => {
    autoRecoveries.current = 0;
    setStatus('loading');
    setAgentDetail(null);
    setDevices([]);
    setCaptures([]);
    setHint(null);
    setDiagnostics(NO_DIAGNOSTICS);
    await hardReset();
    setAttempt((n) => n + 1);
  }, []);

  return { status: effectiveStatus, agentDetail, devices, captures, hint, diagnostics, start, stop, retry };
}