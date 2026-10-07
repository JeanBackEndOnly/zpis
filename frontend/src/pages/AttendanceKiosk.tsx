import { AlertCircle, ArrowLeft, CheckCircle2, Clock, Fingerprint, Info, LogIn, LogOut, ScanFace } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Link } from 'react-router-dom';
import Button from '../components/Button/Button';
import FaceScanner from '../components/biometrics/FaceScanner';
import FingerprintScanner from '../components/biometrics/FingerprintScanner';
import Tabs, { type TabItem } from '../components/Tabs/Tabs';
import { getErrorMessage } from '../lib/getErrorMessage';
import { attendanceService, isKioskKeyRequired, kioskKey } from '../services/attendanceService';
import type { ApiResponse } from '../types/api';
import type { AttendanceScanResult, AttendanceStatus } from '../types/attendance';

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

function toNotice({ message, data }: ApiResponse<AttendanceScanResult>): Notice {
  if (!data.matched || !data.employee) {
    return { tone: 'error', title: 'No match', text: message };
  }
  switch (data.action) {
    case 'time_in':
      return { tone: 'success', title: 'Time in recorded', text: message, result: data };
    case 'time_out':
      return { tone: 'success', title: 'Time out recorded', text: message, result: data };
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
  const ActionIcon = result?.action === 'time_out' ? LogOut : LogIn;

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
                  <LogIn className="h-3.5 w-3.5" /> Time in
                </dt>
                <dd className="font-medium text-gray-900">{result.attendance.time_in ?? '—'}</dd>
              </div>
              <div>
                <dt className="flex items-center gap-1 text-gray-500">
                  <LogOut className="h-3.5 w-3.5" /> Time out
                </dt>
                <dd className="font-medium text-gray-900">{result.attendance.time_out ?? '—'}</dd>
              </div>
            </dl>
          )}

          {result.attendance?.status && (
            <span
              className={`mt-3 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ${statusStyles[result.attendance.status]}`}
            >
              {result.action === 'time_in' || result.action === 'time_out' ? <ActionIcon className="h-3 w-3" /> : null}
              {result.attendance.status}
            </span>
          )}
        </>
      ) : null}

      <p className="mt-3 text-sm">{notice.text}</p>
    </div>
  );
}

/** Public attendance kiosk: scan a fingerprint or a face to time in or time out. */
export default function AttendanceKiosk() {
  const now = useClock();
  const [tab, setTab] = useState<TabId>('fingerprint');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);
  // Changing this key gives the next person a fresh scanner
  const [scannerKey, setScannerKey] = useState(0);
  const [needKey, setNeedKey] = useState(false);
  const [keyInput, setKeyInput] = useState('');

  // Clear the result after a while
  useEffect(() => {
    if (!notice) return;
    const timer = setTimeout(() => setNotice(null), NOTICE_MS);
    return () => clearTimeout(timer);
  }, [notice]);

  function changeTab(next: TabId) {
    setTab(next);
    setNotice(null);
  }

  async function submit(request: () => Promise<ApiResponse<AttendanceScanResult>>) {
    setBusy(true);
    setNotice(null);
    try {
      setNotice(toNotice(await request()));
    } catch (err) {
      if (isKioskKeyRequired(err)) {
        setNeedKey(true);
        return;
      }
      setNotice({ tone: 'error', title: 'Attendance not recorded', text: getErrorMessage(err) });
    } finally {
      setBusy(false);
    }
    setScannerKey((k) => k + 1);
  }

  function saveKey(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    kioskKey.set(keyInput.trim());
    setKeyInput('');
    setNeedKey(false);
    setNotice({ tone: 'info', title: 'Key saved', text: 'Please scan again.' });
    setScannerKey((k) => k + 1);
  }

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
          <div className="flex items-center justify-between gap-3 p-6 pb-4">
            <div className="flex items-center gap-3">
              <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
                <Clock className="h-5 w-5" />
              </span>
              <div>
                <h1 className="text-lg font-semibold tracking-tight">Attendance</h1>
                <p className="text-sm text-gray-500">Scan to time in or time out.</p>
              </div>
            </div>
            <div className="text-right">
              <p className="text-xl font-semibold tabular-nums text-gray-900">
                {now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}
              </p>
              <p className="text-xs text-gray-500">
                {now.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })}
              </p>
            </div>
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

            {tab === 'fingerprint' ? (
              <FingerprintScanner
                key={`fp-${scannerKey}`}
                required={1}
                autoStart
                submitLabel="Record attendance"
                submitting={busy}
                onSubmit={([probe]) => void submit(() => attendanceService.scanFingerprint(probe))}
              />
            ) : (
              <FaceScanner
                key={`face-${scannerKey}`}
                required={1}
                autoStart
                submitLabel="Record attendance"
                submitting={busy}
                onSubmit={([descriptor]) => void submit(() => attendanceService.scanFace(descriptor))}
              />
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