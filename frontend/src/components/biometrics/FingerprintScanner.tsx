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
  /** Start waiting for a finger as soon as the reader is found. On by default everywhere. */
  autoStart?: boolean;
  /** Kiosk use: called once, as soon as a finger is scanned (no button to press). Receives the base64 PNG. */
  onCapture?: (probe: string) => void;
}

const helpText: Record<ReaderStatus, string> = {
  loading: 'Looking for your fingerprint reader...',
  'sdk-error': 'The reader library could not be downloaded. Check your internet connection. Trying again automatically...',
  'no-agent':
    'The fingerprint helper software on this computer did not respond. Make sure the HID DigitalPersona "Lite Client" (Authentication Device Client) is installed and running. Trying again automatically...',
  'no-device':
    'No reader was found. Check that the reader is plugged in (unplug and plug it back in if needed). Trying again automatically...',
  ready: 'Reader found. Starting automatically...',
  starting: 'Starting the reader... one moment.',
  capturing: 'Place your finger on the sensor, then lift it. The red light should be on.',
};

// Kiosk wording: short and calm, one line for the person and one for the details
const kioskText: Record<ReaderStatus, { title: string; sub?: string }> = {
  loading: { title: 'Connecting to the fingerprint reader...' },
  'sdk-error': { title: 'Fingerprint reader unavailable', sub: 'Reconnecting automatically. If this stays, contact IT support.' },
  'no-agent': { title: 'Fingerprint software is not running', sub: 'Reconnecting automatically. If this stays, contact IT support.' },
  'no-device': { title: 'Fingerprint reader not detected', sub: 'Check the USB connection. Reconnecting automatically.' },
  ready: { title: 'Starting the fingerprint reader...' },
  starting: { title: 'Starting the fingerprint reader...', sub: 'One moment.' },
  capturing: { title: 'Place your finger on the reader', sub: 'Hold it steady, then lift.' },
};

export default function FingerprintScanner({
  required,
  onSubmit,
  submitLabel = 'Submit',
  submitting = false,
  autoStart = true,
  onCapture,
}: Props) {
  const { status, agentDetail, devices, captures, hint, diagnostics, start } = useFingerprintReader({ acceptFirst: onCapture !== undefined });
  const autoStarted = useRef(false);
  const captureSent = useRef(false);

  // Start by itself as soon as the reader is found, and again whenever the reader came back after a problem
  useEffect(() => {
    if (!autoStart) return;
    if (status === 'ready' && !autoStarted.current) {
      autoStarted.current = true;
      // Reuse the reader if it is already running (Check-In then Check-Out); keep any scans already taken
      void start({ fresh: false, clear: false });
    } else if (status === 'loading' || status === 'sdk-error' || status === 'no-agent' || status === 'no-device') {
      // The connection was lost and is being rebuilt: start scanning again when the reader is back
      autoStarted.current = false;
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

  const done = captures.length >= required;
  const last = captures[captures.length - 1];
  const problem = status === 'sdk-error' || status === 'no-agent' || status === 'no-device';
  // What the reader has reported so far, so a problem can be located (reader silent vs scans arriving)
  const diagnosticsText = diagnostics.lastError
    ? `Reader: ${diagnostics.lastError}`
    : `Reader activity: ${diagnostics.images} scan(s) received${diagnostics.lastQuality ? `, last quality: ${diagnostics.lastQuality}` : ''}`;

  /* ------------------------------------------------------------ Kiosk view */
  // A clean, single-purpose view: one big scan circle and one short status line. No buttons.
  if (onCapture) {
    const text = done ? { title: 'Verifying...', sub: 'Please wait.' } : kioskText[status];
    // The real reason, so IT support can see what is wrong without opening the console
    const kioskDetail = !done && status === 'no-agent' ? agentDetail : null;

    const ring = done
      ? 'border-green-300 bg-green-50'
      : problem
        ? 'border-red-200 bg-red-50'
        : status === 'capturing'
          ? 'border-red-500 bg-white'
          : 'border-gray-200 bg-white';

    return (
      <div className="flex h-full min-h-0 flex-col items-center justify-center gap-5 text-center">
        <div className="relative flex aspect-square h-[clamp(7rem,32vh,16rem)] items-center justify-center">
          {status === 'capturing' && !done && (
            <span className="absolute inset-0 animate-ping rounded-full bg-red-500/15" aria-hidden="true" />
          )}
          <div
            className={`relative flex h-full w-full items-center justify-center overflow-hidden rounded-full border-4 transition-colors ${ring}`}
          >
            {last ? (
              <img src={last.image} alt="Fingerprint scan" className="h-full w-full object-contain" />
            ) : (
              <Fingerprint
                className={`h-1/2 w-1/2 ${problem ? 'text-red-300' : status === 'capturing' ? 'text-red-600' : 'text-gray-300'}`}
              />
            )}
          </div>
        </div>

        <div role="status" aria-live="polite" className="max-w-sm">
          <p className={`text-lg font-semibold ${problem ? 'text-red-700' : 'text-gray-900'}`}>{text.title}</p>
          {text.sub && <p className="mt-1 text-sm text-gray-500">{text.sub}</p>}
          {kioskDetail && <p className="mt-2 text-xs text-gray-400">{kioskDetail}</p>}
          {!done && status === 'capturing' && hint && <p className="mt-1 text-sm text-amber-700">{hint}</p>}
          {status === 'capturing' && <p className="mt-2 text-xs text-gray-400">{diagnosticsText}</p>}
        </div>
      </div>
    );
  }

  /* ------------------------------------------------- Admin / enrollment view */
  const agentState: StepState =
    status === 'loading' ? 'loading' : status === 'sdk-error' || status === 'no-agent' ? 'fail' : 'done';
  const deviceState: StepState = agentState !== 'done' ? 'pending' : devices.length > 0 ? 'done' : 'fail';
  const scanState: StepState =
    captures.length >= required ? 'done' : status === 'capturing' || status === 'starting' ? 'loading' : 'pending';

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

      {!done && status === 'capturing' && hint && (
        <p role="alert" className="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
          Tip: {hint}
        </p>
      )}
      {status === 'capturing' && <p className="mt-2 text-xs text-gray-400">{diagnosticsText}</p>}

      {done ? (
        <p className="mt-4 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
          {onSubmit ? 'All scans captured.' : 'Your fingerprint reader is working.'}
        </p>
      ) : (
        <p
          className={`mt-4 rounded-lg px-3 py-2 text-sm ${problem ? 'bg-amber-50 text-amber-800' : 'bg-gray-50 text-gray-600'}`}
        >
          {helpText[status]}
          {status === 'no-agent' && agentDetail && <span className="mt-1 block text-xs opacity-80">{agentDetail}</span>}
        </p>
      )}

      {(captures.length > 0 || onSubmit) && (
        <div className="mt-4 flex flex-wrap gap-2">
          {captures.length > 0 && (
            <Button
              variant={done && onSubmit ? 'secondary' : 'primary'}
              onClick={() => void start({ fresh: false, clear: true })}
              disabled={status !== 'capturing'}
            >
              Scan again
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
      )}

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