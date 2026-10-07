import {
  AlertCircle,
  ArrowLeft,
  CheckCircle2,
  Fingerprint,
  Info,
  LogIn,
  LogOut,
  ScanFace,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Link } from 'react-router-dom';
import Button from '../components/Button/Button';
import FaceScanner from '../components/biometrics/FaceScanner';
import FingerprintScanner from '../components/biometrics/FingerprintScanner';
import Tabs, { type TabItem } from '../components/Tabs/Tabs';
import { getErrorMessage } from '../lib/getErrorMessage';
import { attendanceService, isKioskKeyRequired, kioskKey } from '../services/attendanceService';
import type { ApiResponse } from '../types/api';
import type { AttendanceRequest, AttendanceScanResult, AttendanceStatus } from '../types/attendance';

const HOSPITAL_NAME = "Zamboanga Puericulture Maternity & Children's Hospital";

type TabId = 'fingerprint' | 'face';

const tabs: TabItem<TabId>[] = [
  { id: 'fingerprint', label: 'Fingerprint', icon: Fingerprint },
  { id: 'face', label: 'Face recognition', shortLabel: 'Face', icon: ScanFace },
];

type Tone = 'success' | 'info' | 'error';

interface Notice {
  tone: Tone;
  title: string;
  text: string;
  result?: AttendanceScanResult;
}

const toneStyles: Record<Tone, string> = {
  success: 'border-green-200 bg-green-50 text-green-700',
  info: 'border-amber-200 bg-amber-50 text-amber-700',
  error: 'border-red-200 bg-red-50 text-red-700',
};

const statusStyles: Record<AttendanceStatus, string> = {
  present: 'bg-green-100 text-green-700',
  late: 'bg-amber-100 text-amber-700',
  undertime: 'bg-amber-100 text-amber-700',
  leave: 'bg-blue-100 text-blue-700',
  absent: 'bg-red-100 text-red-700',
};

// How long a result stays on screen before the kiosk is ready for the next person
const NOTICE_MS = 10000;
// After a failed scan, wait a moment before the scanner is ready again
const RETRY_MS = 2500;

function toNotice({ message, data }: ApiResponse<AttendanceScanResult>): Notice {
  if (!data.matched || !data.employee) {
    return { tone: 'error', title: 'No match', text: message };
  }
  switch (data.action) {
    case 'time_in':
      return { tone: 'success', title: 'Check-in recorded', text: message, result: data };
    case 'time_out':
      return { tone: 'success', title: 'Check-out recorded', text: message, result: data };
    case 'no_check_in':
      return { tone: 'info', title: 'No check-in found', text: message, result: data };
    case 'too_soon':
      return { tone: 'info', title: 'Too soon to check out', text: message, result: data };
    default:
      return { tone: 'info', title: 'Already recorded', text: message, result: data };
  }
}

function useClock() {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = setInterval(() => setNow(new Date()), 1000);
    return () => clearInterval(timer);
  }, []);
  return now;
}

function NoticeCard({ notice }: { notice: Notice }) {
  const { result } = notice;
  const Icon = notice.tone === 'success' ? CheckCircle2 : notice.tone === 'info' ? Info : AlertCircle;

  return (
    <div className={`rounded-xl border p-5 ${toneStyles[notice.tone]}`} role="status">
      <div className="flex items-center gap-2 text-sm font-semibold">
        <Icon className="h-5 w-5" />
        {notice.title}
      </div>

      {result?.employee ? (
        <>
          <p className="mt-2 text-xl font-semibold text-gray-900">{result.employee.full_name}</p>
          <p className="text-sm text-gray-500">Employee ID: {result.employee.employment_id ?? '—'}</p>

          {result.attendance && (
            <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
              <div>
                <dt className="flex items-center gap-1 text-gray-500">
                  <LogIn className="h-3.5 w-3.5" /> Check-in
                </dt>
                <dd className="font-medium text-gray-900">{result.attendance.time_in ?? '—'}</dd>
              </div>
              <div>
                <dt className="flex items-center gap-1 text-gray-500">
                  <LogOut className="h-3.5 w-3.5" /> Check-out
                </dt>
                <dd className="font-medium text-gray-900">{result.attendance.time_out ?? '—'}</dd>
              </div>
            </dl>
          )}

          {result.attendance?.status && (
            <span
              className={`mt-3 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ${statusStyles[result.attendance.status]}`}
            >
              {result.attendance.status}
            </span>
          )}
        </>
      ) : null}

      <p className="mt-3 text-sm">{notice.text}</p>
    </div>
  );
}

const modeButtons: {
  id: AttendanceRequest;
  label: string;
  hint: string;
  icon: typeof LogIn;
  idle: string;
  active: string;
}[] = [
  {
    id: 'time_in',
    label: 'Check-In',
    hint: 'Arriving for duty',
    icon: LogIn,
    idle: 'border-green-200 bg-white text-green-700 hover:bg-green-50',
    active: 'border-green-600 bg-green-600 text-white shadow-md',
  },
  {
    id: 'time_out',
    label: 'Check-Out',
    hint: 'Leaving duty',
    icon: LogOut,
    idle: 'border-red-200 bg-white text-red-700 hover:bg-red-50',
    active: 'border-red-600 bg-red-600 text-white shadow-md',
  },
];

/** Public attendance kiosk: pick Check-In or Check-Out, then scan a fingerprint or a face. */
export default function AttendanceKiosk() {
  const now = useClock();
  const [mode, setMode] = useState<AttendanceRequest | null>(null);
  const [tab, setTab] = useState<TabId>('fingerprint');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);
  // Changing this key gives the next scan a fresh scanner
  const [scannerKey, setScannerKey] = useState(0);
  const [needKey, setNeedKey] = useState(false);
  const [keyInput, setKeyInput] = useState('');
  const retryTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // Clear the result after a while
  useEffect(() => {
    if (!notice) return;
    const timer = setTimeout(() => setNotice(null), NOTICE_MS);
    return () => clearTimeout(timer);
  }, [notice]);

  // Do not leave a pending retry behind when the page is closed
  useEffect(() => {
    return () => {
      if (retryTimer.current) clearTimeout(retryTimer.current);
    };
  }, []);

  function chooseMode(next: AttendanceRequest) {
    if (retryTimer.current) clearTimeout(retryTimer.current);
    setNotice(null);
    setMode(next);
    setScannerKey((k) => k + 1);
  }

  function changeTab(next: TabId) {
    setTab(next);
    setNotice(null);
  }

  function scheduleRescan() {
    if (retryTimer.current) clearTimeout(retryTimer.current);
    retryTimer.current = setTimeout(() => setScannerKey((k) => k + 1), RETRY_MS);
  }

  async function submit(request: () => Promise<ApiResponse<AttendanceScanResult>>) {
    setBusy(true);
    setNotice(null);
    try {
      const response = await request();
      setNotice(toNotice(response));
      if (response.data.matched) {
        // The employee was identified: go back to the two buttons for the next person
        setMode(null);
        return;
      }
    } catch (err) {
      if (isKioskKeyRequired(err)) {
        setNeedKey(true);
        return;
      }
      setNotice({ tone: 'error', title: 'Attendance not recorded', text: getErrorMessage(err) });
    } finally {
      setBusy(false);
    }
    // Not recognised or an error: keep the chosen button and let the person scan again
    scheduleRescan();
  }

  function saveKey(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    kioskKey.set(keyInput.trim());
    setKeyInput('');
    setNeedKey(false);
    setNotice({ tone: 'info', title: 'Key saved', text: 'Please scan again.' });
    setScannerKey((k) => k + 1);
  }

  const activeMode = modeButtons.find((m) => m.id === mode);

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

        <div className="rounded-2xl border border-gray-200 bg-white shadow-sm">
          <div className="flex items-center gap-4 p-6 pb-4">
            <img src="/logo.jpg" alt="" className="h-16 w-16 shrink-0 object-contain" />
            <div className="min-w-0">
              <p className="text-xs font-semibold uppercase leading-snug tracking-wide text-red-700">{HOSPITAL_NAME}</p>
              <h1 className="mt-1 text-lg font-semibold tracking-tight">Official Attendance</h1>
            </div>
          </div>

          <div className="mx-6 mb-4 flex items-center justify-between rounded-xl bg-gray-50 px-4 py-3">
            <p className="text-sm text-gray-500">
              {now.toLocaleDateString([], { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}
            </p>
            <p className="text-xl font-semibold tabular-nums text-gray-900">
              {now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}
            </p>
          </div>

          {/* Step 1: what do you want to do? */}
          <div className="grid grid-cols-2 gap-3 px-6 pb-5">
            {modeButtons.map((m) => {
              const selected = m.id === mode;
              return (
                <button
                  key={m.id}
                  type="button"
                  onClick={() => chooseMode(m.id)}
                  aria-pressed={selected}
                  className={`flex flex-col items-center gap-1 rounded-xl border-2 px-4 py-4 transition focus:outline-none focus-visible:ring-4 focus-visible:ring-red-500/20 ${
                    selected ? m.active : m.idle
                  }`}
                >
                  <m.icon className="h-6 w-6" />
                  <span className="text-lg font-semibold">{m.label}</span>
                  <span className={`text-xs ${selected ? 'text-white/80' : 'text-gray-500'}`}>{m.hint}</span>
                </button>
              );
            })}
          </div>

          <Tabs tabs={tabs} active={tab} onChange={changeTab} />

          {/* Only the open tab is mounted, so the reader and camera are released when you switch */}
          <div className="p-6">
            {needKey && (
              <form onSubmit={saveKey} className="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4">
                <p className="text-sm font-medium text-amber-800">This kiosk needs its access key.</p>
                <p className="mt-1 text-xs text-amber-700">Ask HR or IT for the key. It is saved on this computer.</p>
                <div className="mt-3 flex gap-2">
                  <input
                    type="password"
                    value={keyInput}
                    onChange={(e) => setKeyInput(e.target.value)}
                    className="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm"
                    placeholder="Kiosk key"
                    autoFocus
                  />
                  <Button type="submit" disabled={keyInput.trim() === ''}>
                    Save
                  </Button>
                </div>
              </form>
            )}

            {mode === null ? (
              <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed border-gray-200 bg-gray-50 px-5 py-10 text-center">
                {tab === 'fingerprint' ? (
                  <Fingerprint className="h-12 w-12 text-gray-300" />
                ) : (
                  <ScanFace className="h-12 w-12 text-gray-300" />
                )}
                <p className="text-sm font-medium text-gray-700">Step 1: press Check-In or Check-Out.</p>
                <p className="text-sm text-gray-500">
                  Step 2: {tab === 'fingerprint' ? 'place your finger on the reader.' : 'look at the camera.'}
                </p>
              </div>
            ) : (
              <>
                <p
                  className={`mb-4 rounded-lg px-3 py-2 text-center text-sm font-semibold ${
                    mode === 'time_in' ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700'
                  }`}
                >
                  {activeMode?.label}: {tab === 'fingerprint' ? 'scan your fingerprint now.' : 'look at the camera now.'}
                </p>
                {tab === 'fingerprint' ? (
                  <FingerprintScanner
                    key={`fp-${scannerKey}`}
                    required={1}
                    autoStart
                    submitting={busy}
                    onCapture={(probe) => void submit(() => attendanceService.scanFingerprint(probe, mode))}
                  />
                ) : (
                  <FaceScanner
                    key={`face-${scannerKey}`}
                    required={1}
                    autoStart
                    submitting={busy}
                    onCapture={(descriptor) => void submit(() => attendanceService.scanFace(descriptor, mode))}
                  />
                )}
              </>
            )}

            <div className="mt-5" aria-live="polite">
              {notice && <NoticeCard notice={notice} />}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}