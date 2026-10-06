import { ArrowLeft, Check, Fingerprint, X } from 'lucide-react';
import { Link } from 'react-router-dom';
import Button from '../components/Button/Button';
import { useFingerprintReader, type ReaderStatus } from '../features/fingerprint/useFingerprintReader';

type StepState = 'pending' | 'loading' | 'done' | 'fail';

function StepIcon({ state }: { state: StepState }) {
  if (state === 'done') {
    return (
      <span className="flex h-6 w-6 items-center justify-center rounded-full bg-green-100 text-green-700">
        <Check className="h-4 w-4" />
      </span>
    );
  }
  if (state === 'fail') {
    return (
      <span className="flex h-6 w-6 items-center justify-center rounded-full bg-red-100 text-red-700">
        <X className="h-4 w-4" />
      </span>
    );
  }
  if (state === 'loading') {
    return <span className="h-6 w-6 animate-spin rounded-full border-2 border-gray-200 border-t-red-600" />;
  }
  return <span className="h-6 w-6 rounded-full border-2 border-gray-200" />;
}

function Step({ state, title, detail }: { state: StepState; title: string; detail: string }) {
  return (
    <li className="flex items-start gap-3">
      <StepIcon state={state} />
      <div>
        <p className="text-sm font-medium text-gray-900">{title}</p>
        <p className="text-xs text-gray-500">{detail}</p>
      </div>
    </li>
  );
}

const helpText: Record<ReaderStatus, string> = {
  loading: 'Looking for your fingerprint reader...',
  'sdk-error': 'The reader library could not be downloaded. Check your internet connection, then press Retry.',
  'no-agent':
    'The fingerprint helper software on this computer did not respond. Install the HID DigitalPersona "Lite Client" (Authentication Device Client), make sure it is running, then press Retry.',
  'no-device':
    'The helper software is running but no reader was found. Unplug the reader, plug it back in, then press Retry.',
  ready: 'Reader found. Press "Start test", then place a finger on the sensor.',
  capturing: 'Waiting for a finger. Place and lift your finger on the sensor. The red light should be on.',
};

export default function FingerprintTest() {
  const { status, devices, capture, captureCount, start, stop, retry } = useFingerprintReader();

  const agentState: StepState =
    status === 'loading' ? 'loading' : status === 'sdk-error' || status === 'no-agent' ? 'fail' : 'done';
  const deviceState: StepState = agentState !== 'done' ? 'pending' : devices.length > 0 ? 'done' : 'fail';
  const captureState: StepState = captureCount > 0 ? 'done' : status === 'capturing' ? 'loading' : 'pending';

  const canStart = status === 'ready';
  const canRetry = status === 'sdk-error' || status === 'no-agent' || status === 'no-device';

  return (
    <div className="min-h-screen bg-gray-50 px-4 py-8">
      <div className="mx-auto w-full max-w-xl">
        <Link
          to="/login"
          className="mb-6 inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 hover:text-red-600"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to sign in
        </Link>

        <div className="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
          <div className="flex items-center gap-3">
            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
              <Fingerprint className="h-5 w-5" />
            </span>
            <div>
              <h1 className="text-lg font-semibold tracking-tight">Fingerprint reader test</h1>
              <p className="text-sm text-gray-500">Check that your U.are.U reader works before you sign in.</p>
            </div>
          </div>

          <ul className="mt-6 space-y-4">
            <Step
              state={agentState}
              title="Reader software"
              detail={
                agentState === 'done'
                  ? 'Connected to the fingerprint helper on this computer.'
                  : 'The helper that lets the browser use the reader.'
              }
            />
            <Step
              state={deviceState}
              title="Reader detected"
              detail={devices.length > 0 ? `${devices.length} reader found.` : 'Plug the reader into a USB port.'}
            />
            <Step
              state={captureState}
              title="Fingerprint captured"
              detail={captureCount > 0 ? `${captureCount} scan(s) received.` : 'Place a finger on the sensor.'}
            />
          </ul>

          <div className="mt-6 flex flex-col items-center gap-4 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-6">
            <div className="flex h-44 w-44 items-center justify-center overflow-hidden rounded-xl bg-white ring-1 ring-gray-200">
              {capture ? (
                <img src={capture.image} alt="Captured fingerprint" className="h-full w-full object-contain" />
              ) : (
                <Fingerprint className="h-16 w-16 text-gray-200" />
              )}
            </div>
            {capture && (
              <p className="text-xs text-gray-500">
                Image quality: <span className="font-medium text-gray-700">{capture.quality}</span> ·{' '}
                {capture.at.toLocaleTimeString()}
              </p>
            )}
          </div>

          {captureCount > 0 ? (
            <p className="mt-4 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
              Your fingerprint reader is working.
            </p>
          ) : (
            <p className="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">{helpText[status]}</p>
          )}

          <div className="mt-4 flex flex-wrap gap-2">
            {status === 'capturing' ? (
              <Button variant="secondary" onClick={() => void stop()}>
                Stop test
              </Button>
            ) : (
              <Button onClick={() => void start()} disabled={!canStart}>
                {captureCount > 0 ? 'Test again' : 'Start test'}
              </Button>
            )}
            {canRetry && (
              <Button variant="secondary" onClick={retry}>
                Retry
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
      </div>
    </div>
  );
}