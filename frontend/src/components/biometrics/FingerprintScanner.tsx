import { Fingerprint } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { useFingerprintReader, type ReaderStatus } from '../../features/fingerprint/useFingerprintReader';
import Button from '../Button/Button';
import ScanSteps, { type ScanStep, type StepState } from './ScanSteps';

interface Props {
  /** How many scans are needed (1 to test or identify, 3 to enroll). */
  required: number;
  /** When given, a button appears after enough scans. Receives the plain base64 PNG scans. */
  onSubmit?: (samples: string[]) => void;
  submitLabel?: string;
  submitting?: boolean;
  /** Start waiting for a finger as soon as the reader is found (kiosk use). */
  autoStart?: boolean;
  /** Kiosk use: called once, as soon as a finger is scanned (no button to press). Receives the base64 PNG. */
  onCapture?: (probe: string) => void;
}

const helpText: Record<ReaderStatus, string> = {
  loading: 'Looking for your fingerprint reader...',
  'sdk-error': 'The reader library could not be downloaded. Check your internet connection, then press Retry.',
  'no-agent':
    'The fingerprint helper software on this computer did not respond. Install the HID DigitalPersona "Lite Client" (Authentication Device Client), make sure it is running, then press Retry.',
  'no-device':
    'The helper software is running but no reader was found. Unplug the reader, plug it back in, then press Retry.',
  ready: 'Reader found. Press "Start scanning", then place a finger on the sensor.',
  capturing: 'Place your finger on the sensor, then lift it. The red light should be on.',
};

export default function FingerprintScanner({
  required,
  onSubmit,
  submitLabel = 'Submit',
  submitting = false,
  autoStart = false,
  onCapture,
}: Props) {
  const { status, devices, captures, start, stop, retry } = useFingerprintReader();
  const autoStarted = useRef(false);
  const captureSent = useRef(false);

  useEffect(() => {
    if (autoStart && status === 'ready' && !autoStarted.current) {
      autoStarted.current = true;
      void start();
    }
  }, [autoStart, status, start]);

  // Kiosk: send the first scan straight away, only once
  useEffect(() => {
    if (!onCapture) return;
    if (captures.length === 0) {
      captureSent.current = false;
      return;
    }
    if (captures.length >= required && !captureSent.current) {
      captureSent.current = true;
      onCapture(captures[captures.length - 1].raw);
    }
  }, [captures, required, onCapture]);

  const agentState: StepState =
    status === 'loading' ? 'loading' : status === 'sdk-error' || status === 'no-agent' ? 'fail' : 'done';
  const deviceState: StepState = agentState !== 'done' ? 'pending' : devices.length > 0 ? 'done' : 'fail';
  const scanState: StepState =
    captures.length >= required ? 'done' : status === 'capturing' ? 'loading' : 'pending';

  const steps: ScanStep[] = [
    {
      state: agentState,
      title: 'Reader software',
      detail: agentState === 'done' ? 'Connected to the fingerprint helper on this computer.' : 'The helper that lets the browser use the reader.',
    },
    {
      state: deviceState,
      title: 'Reader detected',
      detail: devices.length > 0 ? 'Fingerprint reader found.' : 'Plug the reader into a USB port.',
    },
    {
      state: scanState,
      title: required > 1 ? `Scans (${Math.min(captures.length, required)} of ${required})` : 'Fingerprint captured',
      detail: required > 1 ? 'Use the same finger every time. Lift it between scans.' : 'Place a finger on the sensor.',
    },
  ];

  const done = captures.length >= required;
  const last = captures[captures.length - 1];
  const canStart = status === 'ready';
  const canRetry = status === 'sdk-error' || status === 'no-agent' || status === 'no-device';

  return (
    <div>
      <ScanSteps steps={steps} />

      <div className="mt-5 flex flex-col items-center gap-3 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-5">
        <div className="flex h-40 w-40 items-center justify-center overflow-hidden rounded-xl bg-white ring-1 ring-gray-200">
          {last ? (
            <img src={last.image} alt="Latest fingerprint scan" className="h-full w-full object-contain" />
          ) : (
            <Fingerprint className="h-14 w-14 text-gray-200" />
          )}
        </div>
        {required > 1 && (
          <div className="flex gap-2">
            {Array.from({ length: required }, (_, i) => (
              <span key={i} className={`h-2 w-8 rounded-full ${i < captures.length ? 'bg-green-500' : 'bg-gray-200'}`} />
            ))}
          </div>
        )}
        {last && (
          <p className="text-xs text-gray-500">
            Image quality: <span className="font-medium text-gray-700">{last.quality}</span>
          </p>
        )}
      </div>

      {done ? (
        <p className="mt-4 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
          {onCapture
            ? 'Fingerprint scanned. Checking...'
            : onSubmit
              ? 'All scans captured.'
              : 'Your fingerprint reader is working.'}
        </p>
      ) : (
        <p className="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">{helpText[status]}</p>
      )}

      <div className="mt-4 flex flex-wrap gap-2">
        {onCapture ? (
          // Kiosk: scanning starts by itself, so there is nothing to press unless the reader needs a nudge
          status === 'ready' && !done && (
            <Button onClick={() => void start()}>Start scanning</Button>
          )
        ) : status === 'capturing' && !done ? (
          <Button variant="secondary" onClick={() => void stop()}>
            Stop
          </Button>
        ) : (
          <Button variant={done && onSubmit ? 'secondary' : 'primary'} onClick={() => void start()} disabled={!canStart}>
            {captures.length > 0 ? 'Scan again' : 'Start scanning'}
          </Button>
        )}
        {canRetry && (
          <Button variant="secondary" onClick={retry}>
            Retry
          </Button>
        )}
        {onSubmit && (
          <Button
            onClick={() => onSubmit(required === 1 ? [last.raw] : captures.slice(-5).map((c) => c.raw))}
            disabled={!done}
            loading={submitting}
          >
            {submitLabel}
          </Button>
        )}
      </div>

      {status === 'no-agent' && (
        <a
          href="https://crossmatch.hid.gl/lite-client"
          target="_blank"
          rel="noreferrer"
          className="mt-3 inline-block text-sm font-medium text-red-600 hover:text-red-700"
        >
          Download DigitalPersona Lite Client
        </a>
      )}
    </div>
  );
}