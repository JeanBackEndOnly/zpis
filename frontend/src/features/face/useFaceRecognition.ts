import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Camera + face recognition in the browser (face-api.js).
 * A face is turned into 128 numbers ("descriptor"); only those numbers are
 * sent to the server, never the camera picture.
 *
 * Models are downloaded the first time from a CDN. To host them yourself,
 * copy the model folder of @vladmandic/face-api to /public/models and set
 * VITE_FACE_MODELS_URL=/models in frontend/.env.
 */

const MODELS_URL: string =
  import.meta.env.VITE_FACE_MODELS_URL ?? 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api/model/';

type FaceApi = typeof import('@vladmandic/face-api');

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
      await Promise.all([
        faceapi.nets.tinyFaceDetector.loadFromUri(MODELS_URL),
        faceapi.nets.faceLandmark68Net.loadFromUri(MODELS_URL),
        faceapi.nets.faceRecognitionNet.loadFromUri(MODELS_URL),
      ]);
      return faceapi;
    })().catch((err) => {
      facePromise = null; // allow a retry
      throw err;
    });
  }
  return facePromise;
}

function cameraErrorMessage(err: unknown): string {
  const name = err instanceof DOMException ? err.name : '';
  if (name === 'NotAllowedError') return 'Camera permission was denied. Allow camera access in the browser and try again.';
  if (name === 'NotFoundError') return 'No camera was found on this computer.';
  if (name === 'NotReadableError') return 'The camera is being used by another app.';
  if (!navigator.mediaDevices) return 'The camera needs a secure page (https or localhost).';
  return 'The camera or the face models could not be started. Check your internet connection and try again.';
}

export function useFaceRecognition() {
  const videoRef = useRef<HTMLVideoElement | null>(null);
  const streamRef = useRef<MediaStream | null>(null);
  const [status, setStatus] = useState<FaceStatus>('idle');
  const [error, setError] = useState('');

  const stop = useCallback(() => {
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    if (videoRef.current) videoRef.current.srcObject = null;
    setStatus('idle');
  }, []);

  const start = useCallback(async () => {
    setError('');
    setStatus('loading');
    try {
      await loadFaceApi();
      const stream = await navigator.mediaDevices.getUserMedia({
        video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' },
        audio: false,
      });
      streamRef.current = stream;
      const video = videoRef.current;
      if (!video) {
        stream.getTracks().forEach((track) => track.stop());
        setStatus('idle');
        return;
      }
      video.srcObject = stream;
      await video.play();
      setStatus('ready');
    } catch (err) {
      streamRef.current?.getTracks().forEach((track) => track.stop());
      streamRef.current = null;
      setError(cameraErrorMessage(err));
      setStatus('error');
    }
  }, []);

  /** Look at the camera now and return the face as 128 numbers, or null if no face was found. */
  const captureDescriptor = useCallback(async (): Promise<number[] | null> => {
    const video = videoRef.current;
    if (!video || video.readyState < 2) return null;
    const faceapi = await loadFaceApi();
    const result = await faceapi
      .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
      .withFaceLandmarks()
      .withFaceDescriptor();
    if (!result) return null;
    return Array.from(result.descriptor, (value) => Number(value.toFixed(6)));
  }, []);

  // Turn the camera off when leaving the page
  useEffect(() => {
    return () => {
      streamRef.current?.getTracks().forEach((track) => track.stop());
      streamRef.current = null;
    };
  }, []);

  return { videoRef, status, error, start, stop, captureDescriptor };
}