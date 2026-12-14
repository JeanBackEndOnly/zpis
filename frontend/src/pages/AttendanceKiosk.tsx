import { AlertCircle, CheckCircle2, Fingerprint, Info, LogIn, LogOut, RefreshCw, ScanFace } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Button from '../components/Button/Button';
import FaceScanner from '../components/biometrics/FaceScanner';
import FingerprintScanner from '../components/biometrics/FingerprintScanner';
import { preloadFaceApi, releaseSharedCamera } from '../features/face/useFaceRecognition';
import { resetFingerprintReader } from '../features/fingerprint/useFingerprintReader';
import { getErrorMessage } from '../lib/getErrorMessage';
import { attendanceService, isKioskKeyRequired, kioskKey } from '../services/attendanceService';
import type { ApiResponse } from '../types/api';
import type { AttendanceRequest, AttendanceScanResult, AttendanceStatus } from '../types/attendance';

const HOSPITAL_NAME = "Zamboanga Puericulture Maternity & Children's Hospital";

type TabId = 'fingerprint' | 'face';

const methods: { id: TabId; label: string; icon: typeof Fingerprint }[] = [
  { id: 'fingerprint', label: 'Fingerprint', icon: Fingerprint },
  { id: 'face', label: 'Face recognition', icon: ScanFace },
];

type Tone = 'success' | 'info' | 'error';

interface Notice {
  tone: Tone;
  title: string;
  text: string;
  result?: AttendanceScanResult;
}

const toneStyles: Record<Tone, { box: string; icon: string }> = {
  success: { box: 'border-green-200 bg-green-50 text-green-800', icon: 'bg-green-100 text-green-600' },
  info: { box: 'border-amber-200 bg-amber-50 text-amber-800', icon: 'bg-amber-100 text-amber-600' },
  error: { box: 'border-red-200 bg-red-50 text-red-800', icon: 'bg-red-100 text-red-600' },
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
// A "no match" / error message stays this long
const ERROR_NOTICE_MS = 2500;
// After a failed scan, wait a moment before the scanner is ready again
const RETRY_MS = 600;

function toNotice({ message, data }: ApiResponse<AttendanceScanResult>): Notice {
  if (!data.matched || !data.employee) {
    return { tone: 'error', title: 'No match', text: message };
  }
  switch (data.action) {
    case 'time_in':
      return { tone: 'success', title: 'Check-in recorded', text: message, result: data };
    case 'time_out_am':
      return { tone: 'success', title: 'Break time-out recorded', text: message, result: data };
    case 'time_in_pm':
      return { tone: 'success', title: 'Back from break recorded', text: message, result: data };
    case 'time_out':
      return { tone: 'success', title: 'Check-out recorded', text: message, result: data };
    case 'no_check_in':
      return { tone: 'info', title: 'No check-in found', text: message, result: data };
    case 'too_soon':
      return { tone: 'info', title: 'Too soon to scan again', text: message, result: data };
    default:
      return { tone: 'info', title: 'Already recorded', text: message, result: data };
  }
}

// How often the kiosk asks the server for the real time again
const TIME_SYNC_MS = 60000;

interface KioskClock {
  /** The real time, or null until the server has answered the first time. */
  now: Date | null;
  /** Timezone of the hospital (from the server), so the screen does not depend on the PC's timezone. */
  timeZone: string | undefined;
}

/**
 * The clock of the kiosk. It shows the REAL time that the server gives (the server checks it against an outside
 * time source), NOT the clock of this computer. Between two answers it counts with performance.now(), a timer that
 * does not change when somebody edits the date or time of Windows, so changing the PC clock changes nothing here.
 */
function useClock(): KioskClock {
  // The server's time and the value of performance.now() at the moment we received it
  const base = useRef<{ serverMs: number; perfMs: number; timeZone: string } | null>(null);
  const [clock, setClock] = useState<KioskClock>({ now: null, timeZone: undefined });

  useEffect(() => {
    let cancelled = false;

    async function sync() {
      const sentAt = performance.now();
      try {
        const time = await attendanceService.getTime();
        const receivedAt = performance.now();
        if (cancelled) return;
        // Half of the round trip took place after the server read its clock
        base.current = {
          serverMs: time.timestamp_ms + (receivedAt - sentAt) / 2,
          perfMs: receivedAt,
          timeZone: time.timezone,
        };
      } catch {
        // Server not reachable: keep counting from the last answer (scans cannot be saved without the server anyway)
      }
    }

    function tick() {
      const b = base.current;
      if (!b) return;
      setClock({ now: new Date(b.serverMs + (performance.now() - b.perfMs)), timeZone: b.timeZone });
    }

    void sync().then(tick);
    const ticker = setInterval(tick, 1000);
    const syncer = setInterval(() => void sync(), TIME_SYNC_MS);

    return () => {
      cancelled = true;
      clearInterval(ticker);
      clearInterval(syncer);
    };
  }, []);

  return clock;
}

// The four punches of a shift, in the order they are recorded
const punchSlots: {
  key: 'time_in' | 'time_out_am' | 'time_in_pm' | 'time_out';
  label: string;
  icon: typeof LogIn;
}[] = [
  { key: 'time_in', label: 'Time in', icon: LogIn },
  { key: 'time_out_am', label: 'Break out', icon: LogOut },
  { key: 'time_in_pm', label: 'Break in', icon: LogIn },
  { key: 'time_out', label: 'Time out', icon: LogOut },
];

function NoticeCard({ notice }: { notice: Notice }) {
  const { result } = notice;
  const style = toneStyles[notice.tone];
  const Icon = notice.tone === 'success' ? CheckCircle2 : notice.tone === 'info' ? Info : AlertCircle;

  return (
    <div className={`w-full max-w-sm rounded-2xl border p-4 text-center sm:p-5 ${style.box}`}>
      <span className={`mx-auto flex h-10 w-10 items-center justify-center rounded-full ${style.icon}`}>
        <Icon className="h-6 w-6" />
      </span>
      <p className="mt-2 text-xs font-semibold uppercase tracking-wide">{notice.title}</p>

      {result?.employee ? (
        <>
          <p className="mt-2 text-lg font-semibold text-gray-900 sm:text-xl">{result.employee.full_name}</p>
          <p className="text-sm text-gray-500">Employee ID: {result.employee.employment_id ?? '—'}</p>

          {result.attendance && (
            <dl className="mt-3 grid grid-cols-2 gap-3 rounded-xl bg-white/70 p-3 text-sm">
              {punchSlots.map((slot) => {
                const value = result.attendance?.[slot.key] ?? null;
                const justSaved = result.action === slot.key;
                return (
                  <div
                    key={slot.key}
                    className={`rounded-lg px-1 py-1 ${justSaved ? 'bg-white ring-2 ring-current' : ''}`}
                  >
                    <dt className="flex items-center justify-center gap-1 text-gray-500">
                      <slot.icon className="h-3.5 w-3.5" /> {slot.label}
                    </dt>
                    <dd className="mt-0.5 text-base font-semibold text-gray-900">{value ?? '—'}</dd>
                  </div>
                );
              })}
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
      <p className="mt-3 text-xs text-gray-400">Tap anywhere to continue</p>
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
    hint: 'Start of duty / back from break',
    icon: LogIn,
    idle: 'border-gray-200 bg-white text-gray-800 hover:border-green-300 hover:bg-green-50',
    active: 'border-green-600 bg-green-600 text-white shadow-md',
  },
  {
    id: 'time_out',
    label: 'Check-Out',
    hint: 'Going on break / end of duty',
    icon: LogOut,
    idle: 'border-gray-200 bg-white text-gray-800 hover:border-red-300 hover:bg-red-50',
    active: 'border-red-600 bg-red-600 text-white shadow-md',
  },
];

/**
 * Public attendance kiosk: pick Check-In or Check-Out, then scan a fingerprint or a face.
 * - One fixed screen that never scrolls (the page is locked to the window size).
 * - Single-purpose on purpose: no link to the sign-in page. Open it directly at /attendance.
 * - Results and the access-key prompt appear on top of the scan area, so the layout never grows.
 * - Sizes scale with the screen height (vh) so nothing looks zoomed in or overflows.
 * - The Refresh button reconnects the fingerprint reader and restarts the camera.
 * - The clock shows the real time from the server, not the clock of this computer.
 */
export default function AttendanceKiosk() {
  const { now, timeZone } = useClock();
  const [mode, setMode] = useState<AttendanceRequest | null>(null);
  const [tab, setTab] = useState<TabId>('fingerprint');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);
  // Changing this key gives the next scan a fresh scanner
  const [scannerKey, setScannerKey] = useState(0);
  const [needKey, setNeedKey] = useState(false);
  const [keyInput, setKeyInput] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const retryTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // Clear the result after a while
  useEffect(() => {
    if (!notice) return;
    // A failed scan clears quickly so the next try is not held up; a recorded punch stays long enough to read
    const timer = setTimeout(() => setNotice(null), notice.tone === 'error' ? ERROR_NOTICE_MS : NOTICE_MS);
    return () => clearTimeout(timer);
  }, [notice]);

  // Load and warm up the face models as soon as the kiosk opens, so the first face scan is fast
  useEffect(() => {
    preloadFaceApi();
  }, []);

  // Do not leave a pending retry behind (or the camera on) when the page is closed
  useEffect(() => {
    return () => {
      if (retryTimer.current) clearTimeout(retryTimer.current);
      releaseSharedCamera();
    };
  }, []);

  function chooseMode(next: AttendanceRequest) {
    if (retryTimer.current) clearTimeout(retryTimer.current);
    setNotice(null);
    setMode(next);
    setScannerKey((k) => k + 1);
  }

  // Refresh button: forget the last result, reconnect the fingerprint reader and restart the camera
  async function refreshKiosk() {
    if (refreshing) return;
    setRefreshing(true);
    if (retryTimer.current) clearTimeout(retryTimer.current);
    setNotice(null);
    setNeedKey(false);
    setBusy(false);
    releaseSharedCamera(); // the face scanner opens a fresh camera
    try {
      await resetFingerprintReader();
    } catch {
      /* the scanner reconnects by itself anyway */
    }
    setScannerKey((k) => k + 1);
    setRefreshing(false);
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

  // Split the time so the big digits, AM/PM and seconds can sit side by side without wrapping.
  // Until the server has told us the real time, show dashes instead of the (changeable) computer clock.
  const timeParts = now
    ? new Intl.DateTimeFormat([], { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone }).formatToParts(now)
    : [];
  const part = (type: string) => timeParts.find((p) => p.type === type)?.value ?? '';
  const timeText = now ? `${part('hour')}:${part('minute')}` : '--:--';
  const periodText = part('dayPeriod'); // "AM" / "PM" (empty for 24-hour locales)
  const secondsText = now ? part('second') : '--';
  const dateText = now
    ? now.toLocaleDateString([], { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', timeZone })
    : '';
  const yearText = now ? new Intl.DateTimeFormat([], { year: 'numeric', timeZone }).format(now) : '';

  return (
    <div className="fixed inset-0 flex flex-col overflow-hidden bg-gray-100 lg:flex-row">
      {/* Branding + clock (a slim top bar on small screens) */}
      <aside className="relative flex shrink-0 items-center justify-between gap-4 bg-red-700 px-5 py-3 text-white lg:w-[38%] lg:flex-col lg:justify-center lg:gap-[3vh] lg:overflow-hidden lg:px-8 lg:pb-14 lg:pt-6 lg:text-center">
        <div className="pointer-events-none absolute -right-24 -top-24 hidden h-72 w-72 rounded-full bg-white/10 lg:block" />
        <div className="pointer-events-none absolute -bottom-32 -left-20 hidden h-80 w-80 rounded-full bg-white/5 lg:block" />

        <div className="relative flex min-w-0 items-center gap-3 lg:flex-col lg:gap-0">
          <div className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white shadow-xl ring-4 ring-white/30 lg:h-[clamp(5rem,16vh,8rem)] lg:w-[clamp(5rem,16vh,8rem)]">
            <img src="/logo.jpg" alt="" className="h-full w-full object-contain" />
          </div>
          <div className="min-w-0 lg:mt-[2vh]">
            <p className="max-w-md text-[11px] font-semibold uppercase leading-snug tracking-wide sm:text-xs lg:text-[clamp(0.9rem,2.4vh,1.4rem)] lg:leading-tight">
              {HOSPITAL_NAME}
            </p>
            <p className="mt-1.5 hidden text-sm text-red-100 lg:block">Official Attendance</p>
          </div>
        </div>

        <div className="relative shrink-0 text-right lg:text-center">
          <p className="flex items-baseline justify-end gap-1 whitespace-nowrap font-semibold tabular-nums leading-none text-white lg:justify-center lg:gap-2">
            <span className="text-2xl lg:text-[min(9vh,4.5vw)]">{timeText}</span>
            <span className="flex flex-col items-start gap-0.5 text-sm text-red-200 lg:text-[min(2.6vh,1.3vw)] lg:leading-none">
              {periodText && <span>{periodText}</span>}
              <span>{secondsText}</span>
            </span>
          </p>
          <p className="mt-1 hidden text-xs text-red-100 sm:block lg:mt-[1vh] lg:text-base">{dateText}</p>
        </div>

        <p className="absolute bottom-3 hidden text-xs text-red-200 lg:block">
          &copy; {yearText} {HOSPITAL_NAME}
        </p>
      </aside>

      {/* Attendance card */}
      <main className="flex min-h-0 flex-1 items-center justify-center p-4 sm:p-6 lg:p-8">
        <div className="flex h-full max-h-[40rem] w-full max-w-xl flex-col rounded-3xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
          <div className="flex shrink-0 items-start justify-between gap-3">
            <div className="min-w-0">
              <h1 className="text-lg font-semibold tracking-tight text-gray-900 sm:text-xl">Attendance</h1>
              <p className="mt-0.5 hidden text-sm text-gray-500 sm:block">
                Choose Check-In or Check-Out, then verify your identity. Four scans per shift: time in, break out, break in, time out.
              </p>
            </div>
            <Button
              variant="secondary"
              onClick={() => void refreshKiosk()}
              disabled={refreshing}
              aria-label="Refresh the scanner"
              title="Refresh the scanner"
            >
              <RefreshCw className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`} />
              {refreshing ? 'Refreshing...' : 'Refresh'}
            </Button>
          </div>

          {/* Step 1: what do you want to do? */}
          <div className="mt-3 grid shrink-0 grid-cols-2 gap-3">
            {modeButtons.map((m) => {
              const selected = m.id === mode;
              return (
                <button
                  key={m.id}
                  type="button"
                  onClick={() => chooseMode(m.id)}
                  aria-pressed={selected}
                  className={`flex items-center justify-center gap-2.5 rounded-2xl border-2 px-3 py-2.5 text-left transition focus:outline-none focus-visible:ring-4 focus-visible:ring-red-500/20 sm:py-3 ${
                    selected ? m.active : m.idle
                  }`}
                >
                  <m.icon className="h-5 w-5 shrink-0" />
                  <span className="min-w-0">
                    <span className="block text-sm font-semibold leading-tight sm:text-base">{m.label}</span>
                    <span className={`hidden text-xs sm:block ${selected ? 'text-white/80' : 'text-gray-500'}`}>
                      {m.hint}
                    </span>
                  </span>
                </button>
              );
            })}
          </div>

          {/* Step 2: how do you want to verify? */}
          <div role="tablist" className="mt-3 grid shrink-0 grid-cols-2 gap-1 rounded-xl bg-gray-100 p-1">
            {methods.map((m) => {
              const active = m.id === tab;
              return (
                <button
                  key={m.id}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  onClick={() => changeTab(m.id)}
                  className={`flex items-center justify-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                    active ? 'bg-white text-red-700 shadow-sm' : 'text-gray-500 hover:text-gray-800'
                  }`}
                >
                  <m.icon className="h-4 w-4" />
                  {m.label}
                </button>
              );
            })}
          </div>

          {/* Scan area: the scanner, the result and the key prompt all live inside this fixed box */}
          <div className="relative mt-3 min-h-0 flex-1 overflow-hidden rounded-2xl border border-gray-100 bg-gray-50">
            <div className="h-full w-full p-3">
              {mode === null ? (
                <div className="flex h-full flex-col items-center justify-center gap-3 text-center">
                  <div className="flex aspect-square h-[clamp(4rem,16vh,7rem)] items-center justify-center rounded-full bg-white ring-1 ring-gray-200">
                    {tab === 'fingerprint' ? (
                      <Fingerprint className="h-1/2 w-1/2 text-gray-300" />
                    ) : (
                      <ScanFace className="h-1/2 w-1/2 text-gray-300" />
                    )}
                  </div>
                  <p className="text-sm font-medium text-gray-700">Select Check-In or Check-Out to begin</p>
                </div>
              ) : tab === 'fingerprint' ? (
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
            </div>

            {/* Access key (first use on this computer) */}
            {needKey && (
              <div className="absolute inset-0 z-20 flex items-center justify-center bg-white p-5">
                <form onSubmit={saveKey} className="w-full max-w-sm text-center">
                  <p className="text-base font-semibold text-gray-900">This kiosk needs its access key</p>
                  <p className="mt-1 text-sm text-gray-500">Ask HR or IT for the key. It is saved on this computer.</p>
                  <div className="mt-4 flex gap-2">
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
              </div>
            )}

            {/* Result of the last scan */}
            {notice && (
              <div
                role="status"
                aria-live="polite"
                onClick={() => setNotice(null)}
                className="absolute inset-0 z-10 flex cursor-pointer items-center justify-center bg-white/95 p-4 backdrop-blur-sm"
              >
                <NoticeCard notice={notice} />
              </div>
            )}
          </div>
        </div>
      </main>
    </div>
  );
}