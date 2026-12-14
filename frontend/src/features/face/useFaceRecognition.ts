import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Camera + face recognition in the browser (face-api.js).
 * A face is turned into 128 numbers ("descriptor"); only those numbers are
 * sent to the server, never the camera picture.
 *
 * Speed notes (kiosk):
 * - The models are served from this app (/public/models), not from the internet, so the
 *   6.8 MB download is local and the browser keeps it in its cache.
 *   To use a CDN again, set VITE_FACE_MODELS_URL in frontend/.env.
 * - The models are loaded and "warmed up" as soon as the kiosk page opens (preloadFaceApi),
 *   so the first scan does not pay the one-time GPU start-up cost.
 * - The camera is opened at the same time as the models are loading, and on the kiosk it is
 *   kept open between scans instead of being restarted for every person.
 * - The kiosk does NOT ask for a blink any more (VITE_FACE_LIVENESS defaults to off): the first clear
 *   face close to the camera is read and sent straight away. It also uses a smaller detector size
 *   (224) than enrollment (320), which makes each look at the camera roughly twice as fast.
 */

const MODELS_URL: string = import.meta.env.VITE_FACE_MODELS_URL ?? '/models';

// Used only when the local /models folder cannot be read (for example the folder is missing).
// Same model files, served from a public CDN.
const FALLBACK_MODELS_URL = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/model';

type FaceApi = typeof import('@vladmandic/face-api');

// Detector size: bigger = more accurate but slower. The kiosk uses the fast size, enrollment the careful one.
const KIOSK_INPUT_SIZE = 224;
const ENROLL_INPUT_SIZE = 320;
// Kiosk only: the face must fill at least this part of the picture's width (the person is standing at the kiosk).
// Raise it if people walking past get scanned; lower it if people have to stand too close.
const KIOSK_MIN_FACE_RATIO = 0.18;
// Kiosk only: ignore blurry / unsure detections
const KIOSK_MIN_SCORE = 0.6;

export type FaceStatus =
  | 'idle' // camera off
  | 'loading' // downloading the face models / starting the camera
  | 'ready' // camera on, ready to capture
  | 'error';

let facePromise: Promise<FaceApi> | null = null;

/** Load the library and models once for the whole app. */
function loadFaceApi(): Promise<FaceApi> {
  if (!facePromise) {
    facePromise = (async () => {
      const faceapi = await import('@vladmandic/face-api');
      // Prefer the graphics card (WebGL); if it is not available the library falls back by itself
      // (the library's type definitions only list part of tfjs, so describe the three calls we use)
      const tf = faceapi.tf as unknown as {
        setBackend(name: string): Promise<boolean>;
        ready(): Promise<void>;
        enableProdMode(): void;
      };
      try {
        await tf.setBackend('webgl');
      } catch {
        /* keep the default backend */
      }
      await tf.ready();
      tf.enableProdMode();
      await loadModels(faceapi);
      await warmUp(faceapi);
      return faceapi;
    })().catch((err) => {
      facePromise = null; // allow a retry
      throw err;
    });
  }
  return facePromise;
}

/** Load the three models from one folder (or web address). */
function loadModelsFrom(faceapi: FaceApi, url: string): Promise<unknown> {
  return Promise.all([
    faceapi.nets.tinyFaceDetector.loadFromUri(url),
    faceapi.nets.faceLandmark68Net.loadFromUri(url),
    faceapi.nets.faceRecognitionNet.loadFromUri(url),
  ]);
}

/** Local folder first (fast, works offline); if that fails, try the CDN before giving up. */
async function loadModels(faceapi: FaceApi): Promise<void> {
  try {
    await loadModelsFrom(faceapi, MODELS_URL);
  } catch (localError) {
    console.warn(`Face models could not be loaded from "${MODELS_URL}". Trying the CDN instead.`, localError);
    try {
      await loadModelsFrom(faceapi, FALLBACK_MODELS_URL);
    } catch (cdnError) {
      console.error('Face models could not be loaded from the CDN either.', cdnError);
      throw new FaceModelsError();
    }
  }
}

/** The face models (not the camera) could not be loaded. */
class FaceModelsError extends Error {
  constructor() {
    super('Face models could not be loaded');
    this.name = 'FaceModelsError';
  }
}

/**
 * The first run of each model compiles its GPU programs, which takes a second or two.
 * Doing one throw-away run on a blank picture here moves that wait to page load.
 */
async function warmUp(faceapi: FaceApi): Promise<void> {
  try {
    const canvas = document.createElement('canvas');
    canvas.width = 320;
    canvas.height = 320;
    canvas.getContext('2d')?.fillRect(0, 0, 320, 320);
    for (const inputSize of [160, KIOSK_INPUT_SIZE, ENROLL_INPUT_SIZE]) {
      await faceapi.detectSingleFace(canvas, new faceapi.TinyFaceDetectorOptions({ inputSize })).withFaceLandmarks();
    }
    const aligned = document.createElement('canvas');
    aligned.width = 150;
    aligned.height = 150;
    await faceapi.nets.faceRecognitionNet.computeFaceDescriptor(aligned);
  } catch {
    /* warm-up is only an optimisation */
  }
}

/** Start loading the face models now (call when the kiosk page opens). Errors show up later on start(). */
export function preloadFaceApi(): void {
  void loadFaceApi().catch(() => undefined);
}

/* ---------------------------------------------------------------- Shared camera (kiosk) */

// How long the kiosk keeps the camera open after the face scanner is closed
const CAMERA_IDLE_MS = 60000;

let sharedStream: MediaStream | null = null;
let releaseTimer: ReturnType<typeof setTimeout> | null = null;

function cancelCameraRelease() {
  if (releaseTimer) clearTimeout(releaseTimer);
  releaseTimer = null;
}

/** Turn the shared kiosk camera off now. */
export function releaseSharedCamera() {
  cancelCameraRelease();
  sharedStream?.getTracks().forEach((track) => track.stop());
  sharedStream = null;
}

function releaseSharedCameraSoon() {
  cancelCameraRelease();
  releaseTimer = setTimeout(releaseSharedCamera, CAMERA_IDLE_MS);
}

async function openCamera(keepAlive: boolean): Promise<MediaStream> {
  if (!navigator.mediaDevices?.getUserMedia) throw new DOMException('No camera API', 'SecurityError');
  if (keepAlive) {
    cancelCameraRelease();
    if (sharedStream?.getVideoTracks().some((track) => track.readyState === 'live')) return sharedStream;
  }
  let stream: MediaStream;
  try {
    stream = await navigator.mediaDevices.getUserMedia({
      video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' },
      audio: false,
    });
  } catch (err) {
    // Some webcams reject the constraints above: try again with the plain default camera
    const name = err instanceof DOMException ? err.name : '';
    if (name !== 'OverconstrainedError' && name !== 'NotFoundError') throw err;
    stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
  }
  if (keepAlive) sharedStream = stream;
  return stream;
}

/**
 * Blink liveness is OFF by default now: the face is recognised and the attendance is saved right away.
 * To ask for a blink again, set VITE_FACE_LIVENESS=on in frontend/.env (then restart npm run dev / rebuild).
 */
export const LIVENESS_REQUIRED: boolean = String(import.meta.env.VITE_FACE_LIVENESS ?? 'off').toLowerCase() === 'on';

/*
 * Blink detection (eye aspect ratio, "EAR").
 * The EAR of an open eye differs a lot between people, cameras and distances (0.22 to 0.38),
 * and the 68-point landmark model rarely makes a closed eye look "very" closed. So instead of fixed
 * numbers, we learn each person's own open-eye EAR (the baseline) and count a blink when the EAR
 * drops clearly below it and then comes back up.
 */
const CLOSE_RATIO = 0.82; // closed when EAR < baseline x 0.82
const REOPEN_RATIO = 0.92; // open again when EAR >= baseline x 0.92
const MIN_BASELINE = 0.2; // below this the eyes are probably already closed / not a usable reading
const WARMUP_FRAMES = 3; // frames with open eyes needed to learn the baseline
const LOST_FRAMES_RESET = 12; // forget everything after the face was gone this many frames in a row

type Point = { x: number; y: number };

type CaptureOptions = { inputSize?: number; minFaceRatio?: number; minScore?: number };

const KIOSK_CAPTURE: CaptureOptions = {
  inputSize: KIOSK_INPUT_SIZE,
  minFaceRatio: KIOSK_MIN_FACE_RATIO,
  minScore: KIOSK_MIN_SCORE,
};

function eyeAspectRatio(eye: Point[]): number {
  const dist = (a: Point, b: Point) => Math.hypot(a.x - b.x, a.y - b.y);
  return (dist(eye[1], eye[5]) + dist(eye[2], eye[4])) / (2 * dist(eye[0], eye[3]));
}

const nextTick = () => new Promise<void>((resolve) => setTimeout(resolve, 0));

function cameraErrorMessage(err: unknown): string {
  const name = err instanceof DOMException ? err.name : '';
  if (err instanceof FaceModelsError) {
    return 'The face recognition files could not be loaded. Make sure the folder frontend/public/models exists, or check the internet connection, then press Retry.';
  }
  if (!navigator.mediaDevices) return 'The camera needs a secure page (https or localhost).';
  if (name === 'NotAllowedError' || name === 'SecurityError') {
    return 'Camera permission was denied. Click the camera icon in the address bar, allow access, then press Retry.';
  }
  if (name === 'NotFoundError' || name === 'OverconstrainedError') return 'No camera was found on this computer.';
  if (name === 'NotReadableError' || name === 'AbortError') {
    return 'The camera is being used by another app or tab. Close it and press Retry.';
  }
  return 'The camera could not be started. Please press Retry.';
}

/**
 * @param keepCameraAlive kiosk use: leave the camera open between scans (it is closed after a minute
 *   of not being used, or by releaseSharedCamera) so the next person does not wait for it to restart.
 */
export function useFaceRecognition({ keepCameraAlive = false }: { keepCameraAlive?: boolean } = {}) {
  const videoRef = useRef<HTMLVideoElement | null>(null);
  const streamRef = useRef<MediaStream | null>(null);
  const [status, setStatus] = useState<FaceStatus>('idle');
  const [error, setError] = useState('');

  const stop = useCallback(() => {
    if (keepCameraAlive) releaseSharedCamera();
    else streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    if (videoRef.current) videoRef.current.srcObject = null;
    setStatus('idle');
  }, [keepCameraAlive]);

  const start = useCallback(async () => {
    setError('');
    setStatus('loading');
    // Open the camera while the models load, instead of one after the other
    const cameraPromise = openCamera(keepCameraAlive);
    cameraPromise.catch(() => undefined); // errors are handled below; avoids an "unhandled" warning
    try {
      try {
        await loadFaceApi();
      } catch (err) {
        // The camera may have opened anyway: do not leave it on
        void cameraPromise.then(
          (opened) => {
            if (!keepCameraAlive) opened.getTracks().forEach((track) => track.stop());
          },
          () => undefined,
        );
        // Anything that fails while loading the library or models is a "models" problem, not a camera problem
        throw err instanceof FaceModelsError ? err : new FaceModelsError();
      }
      const stream = await cameraPromise;
      streamRef.current = stream;
      const video = videoRef.current;
      if (!video) {
        if (keepCameraAlive) releaseSharedCameraSoon();
        else stream.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        setStatus('idle');
        return;
      }
      video.srcObject = stream;
      await video.play();
      setStatus('ready');
    } catch (err) {
      if (keepCameraAlive) releaseSharedCamera();
      else streamRef.current?.getTracks().forEach((track) => track.stop());
      streamRef.current = null;
      setError(cameraErrorMessage(err));
      setStatus('error');
    }
  }, [keepCameraAlive]);

  /**
   * Look at the camera now and return the face as 128 numbers, or null if no (clear) face was found.
   * Without options this is the careful capture used for enrollment and the admin test button.
   */
  const captureDescriptor = useCallback(async (options: CaptureOptions = {}): Promise<number[] | null> => {
    const { inputSize = ENROLL_INPUT_SIZE, minFaceRatio = 0, minScore = 0.5 } = options;
    const video = videoRef.current;
    if (!video || video.readyState < 2) return null;
    const faceapi = await loadFaceApi();
    const result = await faceapi
      .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize, scoreThreshold: 0.5 }))
      .withFaceLandmarks()
      .withFaceDescriptor();
    if (!result) return null;
    if (result.detection.score < minScore) return null;
    if (result.detection.relativeBox.width < minFaceRatio) return null; // too far away to read reliably
    return Array.from(result.descriptor, (value) => Number(value.toFixed(6)));
  }, []);

  /**
   * Liveness check for the kiosk: wait for the person to blink once, then return the face as 128 numbers.
   * A photo held up to the camera never blinks, so it times out and returns null.
   * By default (VITE_FACE_LIVENESS off) no blink is needed: the first clear face close to the camera is captured right away.
   * (This runs in the browser, so it protects against a photo shown to the kiosk camera.
   * Protection against someone calling the API directly is the kiosk key and the IP allow-list on the server.)
   */
  const captureLiveDescriptor = useCallback(
    async (timeoutMs = 10000): Promise<number[] | null> => {
      const video = videoRef.current;
      if (!video || video.readyState < 2) return null;
      if (!LIVENESS_REQUIRED) return await captureDescriptor(KIOSK_CAPTURE);

      const faceapi = await loadFaceApi();
      // A smaller input makes each check faster, so a quick blink is not missed
      const options = new faceapi.TinyFaceDetectorOptions({ inputSize: 160, scoreThreshold: 0.4 });
      const deadline = Date.now() + timeoutMs;

      let baseline = 0; // this person's open-eye EAR
      let openFrames = 0;
      let closed = false;
      let lostFrames = 0;

      while (Date.now() < deadline) {
        if (!videoRef.current || !streamRef.current) return null; // camera was stopped
        const found = await faceapi.detectSingleFace(video, options).withFaceLandmarks();

        if (!found) {
          // A face can disappear for a moment while blinking or moving; only start over after a while
          lostFrames += 1;
          if (lostFrames >= LOST_FRAMES_RESET) {
            baseline = 0;
            openFrames = 0;
            closed = false;
          }
        } else {
          lostFrames = 0;
          const ear =
            (eyeAspectRatio(found.landmarks.getLeftEye()) + eyeAspectRatio(found.landmarks.getRightEye())) / 2;

          if (Number.isFinite(ear)) {
            if (!closed) {
              // Learn the open-eye level: jump up fast, drift down slowly
              baseline = baseline === 0 ? ear : ear > baseline ? baseline * 0.6 + ear * 0.4 : baseline * 0.97 + ear * 0.03;
              if (ear >= baseline * REOPEN_RATIO) openFrames += 1;
            }

            if (openFrames >= WARMUP_FRAMES && baseline >= MIN_BASELINE) {
              if (!closed && ear < baseline * CLOSE_RATIO) {
                closed = true; // eyes just closed
              } else if (closed && ear >= baseline * REOPEN_RATIO) {
                // eyes closed, then open again = one blink. Read the face (try a few times if a frame fails).
                for (let i = 0; i < 3; i += 1) {
                  const descriptor = await captureDescriptor(KIOSK_CAPTURE);
                  if (descriptor) return descriptor;
                }
                closed = false;
                openFrames = 0;
              }
            }
          }
        }

        await nextTick();
      }

      return null;
    },
    [captureDescriptor],
  );

  // Turn the camera off when leaving the page (the kiosk keeps it for a minute for the next scan)
  useEffect(() => {
    return () => {
      if (keepCameraAlive) releaseSharedCameraSoon();
      else streamRef.current?.getTracks().forEach((track) => track.stop());
      streamRef.current = null;
    };
  }, [keepCameraAlive]);

  return { videoRef, status, error, start, stop, captureDescriptor, captureLiveDescriptor };
}