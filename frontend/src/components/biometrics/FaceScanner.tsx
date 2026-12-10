import { ScanFace } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { LIVENESS_REQUIRED, useFaceRecognition } from '../../features/face/useFaceRecognition';
import Button from '../Button/Button';
import ScanSteps, { type ScanStep, type StepState } from './ScanSteps';

interface Props {
  /** How many captures are needed (1 to test or identify, 3 to enroll). */
  required: number;
  /** When given, a button appears after enough captures. Receives the face descriptors. */
  onSubmit?: (descriptors: number[][]) => void;
  submitLabel?: string;
  submitting?: boolean;
  /** Turn the camera on as soon as the scanner appears (kiosk use). */
  autoStart?: boolean;
  /** Kiosk use: the camera looks for a face by itself and calls this once when it finds one. */
  onCapture?: (descriptor: number[]) => void;
}

const poseHints = ['Look straight at the camera.', 'Turn your head slightly to the left.', 'Turn your head slightly to the right.'];

export default function FaceScanner({
  required,
  onSubmit,
  submitLabel = 'Submit',
  submitting = false,
  autoStart = false,
  onCapture,
}: Props) {
  const autoScan = onCapture !== undefined;
  // Kiosk: keep the camera open between scans so the next person does not wait for it to restart
  const { videoRef, status, error, start, stop, captureDescriptor, captureLiveDescriptor } = useFaceRecognition({
    keepCameraAlive: autoScan,
  });
  const [descriptors, setDescriptors] = useState<number[][]>([]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const autoStarted = useRef(false);
  const onCaptureRef = useRef(onCapture);
  const captureSent = useRef(false);

  useEffect(() => {
    onCaptureRef.current = onCapture;
  });

  useEffect(() => {
    if (autoStart && !autoStarted.current) {
      autoStarted.current = true;
      void start();
    }
  }, [autoStart, start]);

  // Kiosk: wait for a live face (the person must blink once), send the first one found, only once
  useEffect(() => {
    if (!autoScan || status !== 'ready') return;
    let cancelled = false;
    let timer: ReturnType<typeof setTimeout>;

    const look = async () => {
      if (cancelled || captureSent.current) return;
      try {
        const descriptor = await captureLiveDescriptor();
        if (cancelled) return;
        if (descriptor) {
          captureSent.current = true;
          setDescriptors([descriptor]);
          onCaptureRef.current?.(descriptor);
          return;
        }
      } catch {
        // could not read this frame, try the next one
      }
      timer = setTimeout(() => void look(), 0);
    };

    timer = setTimeout(() => void look(), 0);
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [autoScan, status, captureLiveDescriptor]);

  const cameraState: StepState = status === 'loading' ? 'loading' : status === 'ready' ? 'done' : status === 'error' ? 'fail' : 'pending';
  const done = descriptors.length >= required;
  const captureState: StepState = done ? 'done' : 'pending';

  const steps: ScanStep[] = [
    {
      state: cameraState,
      title: 'Camera',
      detail:
        status === 'loading'
          ? 'Loading the face models and starting the camera...'
          : status === 'ready'
            ? 'Camera is on.'
            : 'Allow camera access when the browser asks.',
    },
    {
      state: captureState,
      title: required > 1 ? `Face captures (${Math.min(descriptors.length, required)} of ${required})` : 'Face captured',
      detail: required > 1 ? (poseHints[descriptors.length] ?? 'All captures taken.') : 'Look at the camera in good light.',
    },
  ];

  async function handleCapture() {
    setBusy(true);
    setMessage('');
    try {
      const descriptor = await captureDescriptor();
      if (!descriptor) {
        setMessage('No face was detected. Face the camera in good light and try again.');
        return;
      }
      setDescriptors((prev) => [...prev, descriptor].slice(-5));
    } catch {
      setMessage('The face could not be read. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  function handleReset() {
    setDescriptors([]);
    setMessage('');
  }

  /* ------------------------------------------------------------ Kiosk view */
  // A clean, single-purpose view: one framed camera picture and one short status line.
  if (autoScan) {
    const failed = status === 'error' || !!error;
    const title = failed
      ? 'Camera unavailable'
      : done
        ? 'Verifying...'
        : status === 'ready'
          ? LIVENESS_REQUIRED
            ? 'Look at the camera and blink once'
            : 'Look at the camera'
          : status === 'loading'
            ? 'Starting the camera...'
            : 'Camera is off';
    const sub = failed ? (error ?? 'Allow camera access, or contact IT support.') : done ? 'Please wait.' : undefined;

    return (
      <div className="flex h-full min-h-0 flex-col items-center justify-center gap-4 text-center">
        <div
          className={`relative aspect-[4/3] h-[clamp(9rem,40vh,22rem)] max-w-full overflow-hidden rounded-2xl bg-gray-900 ring-4 transition ${
            done ? 'ring-green-300' : failed ? 'ring-red-200' : status === 'ready' ? 'ring-red-500/40' : 'ring-gray-100'
          }`}
        >
          <video ref={videoRef} playsInline muted className="h-full w-full -scale-x-100 object-cover" />

          {status === 'ready' && !done && (
            <div className="pointer-events-none absolute inset-5 rounded-xl border-2 border-white/60" aria-hidden="true" />
          )}

          {status !== 'ready' && (
            <div className="absolute inset-0 flex items-center justify-center bg-gray-100">
              <ScanFace className={`h-1/3 w-1/3 ${failed ? 'text-red-300' : 'text-gray-300'}`} />
            </div>
          )}
        </div>

        <div role="status" aria-live="polite" className="max-w-sm">
          <p className={`text-lg font-semibold ${failed ? 'text-red-700' : 'text-gray-900'}`}>{title}</p>
          {sub && <p className="mt-1 text-sm text-gray-500">{sub}</p>}
        </div>

        {status !== 'ready' && status !== 'loading' && !done && (
          <Button onClick={() => void start()}>{failed ? 'Retry' : 'Start camera'}</Button>
        )}
      </div>
    );
  }

  /* ------------------------------------------------- Admin / enrollment view */
  return (
    <div>
      <ScanSteps steps={steps} />

      <div className="mt-5 flex flex-col items-center gap-3 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-5">
        <div className="relative flex h-60 w-full max-w-xs items-center justify-center overflow-hidden rounded-xl bg-gray-900 ring-1 ring-gray-200">
          <video ref={videoRef} playsInline muted className="h-full w-full -scale-x-100 object-cover" />
          {status !== 'ready' && (
            <div className="absolute inset-0 flex items-center justify-center bg-gray-100">
              <ScanFace className="h-14 w-14 text-gray-300" />
            </div>
          )}
        </div>
        {required > 1 && (
          <div className="flex gap-2">
            {Array.from({ length: required }, (_, i) => (
              <span key={i} className={`h-2 w-8 rounded-full ${i < descriptors.length ? 'bg-green-500' : 'bg-gray-200'}`} />
            ))}
          </div>
        )}
      </div>

      {error ? (
        <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>
      ) : message ? (
        <p className="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">{message}</p>
      ) : done ? (
        <p className="mt-4 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
          {onSubmit ? 'All captures taken.' : 'Your camera and face recognition are working.'}
        </p>
      ) : (
        <p className="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">
          {status === 'ready' ? 'Press "Capture face" when you are in position.' : 'Press "Start camera" to begin.'}
        </p>
      )}

      <div className="mt-4 flex flex-wrap gap-2">
        {status === 'ready' ? (
          <>
            <Button onClick={() => void handleCapture()} loading={busy} disabled={done && !!onSubmit}>
              Capture face
            </Button>
            <Button variant="secondary" onClick={stop}>
              Stop camera
            </Button>
          </>
        ) : (
          <Button onClick={() => void start()} loading={status === 'loading'}>
            Start camera
          </Button>
        )}
        {descriptors.length > 0 && (
          <Button variant="secondary" onClick={handleReset}>
            Start over
          </Button>
        )}
        {onSubmit && (
          <Button
            onClick={() => onSubmit(required === 1 ? [descriptors[descriptors.length - 1]] : descriptors)}
            disabled={!done}
            loading={submitting}
          >
            {submitLabel}
          </Button>
        )}
      </div>
    </div>
  );
}