import {
  CalendarClock,
  CalendarDays,
  Clock,
  Megaphone,
  UserCheck,
  type LucideIcon,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../features/auth/useAuth';
import { toIso } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { headDashboardService } from '../../services/head/dashboardService';
import { myScheduleService } from '../../services/head/myScheduleService';
import type { HeadDashboardSummary } from '../../types/head/dashboard';
import type { MyShift } from '../../types/hr/schedule';

const statusLabels: Record<string, string> = {
  present: 'Present',
  late: 'Late',
  leave: 'On leave',
  absent: 'Absent',
  undertime: 'Undertime',
};

const statusStyles: Record<string, string> = {
  present: 'bg-green-50 text-green-700 ring-green-600/20',
  late: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  undertime: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  leave: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  absent: 'bg-red-50 text-red-700 ring-red-600/20',
};

const creditLabels: Record<string, string> = {
  vacation: 'Vacation leave',
  sick: 'Sick leave',
  special: 'Special leave',
};

const scheduleRows: { key: 'draft' | 'submitted' | 'approved' | 'rejected'; label: string }[] = [
  { key: 'draft', label: 'Draft' },
  { key: 'submitted', label: 'Waiting for HR' },
  { key: 'approved', label: 'Approved' },
  { key: 'rejected', label: 'Rejected' },
];

const humanize = (value: string) => {
  const text = value.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
};

// 1 -> "1", 1.5 -> "1.5"
const days = (value: number) => String(Number(value.toFixed(2)));

function StatCard({
  label,
  value,
  hint,
  to,
  icon: Icon,
}: {
  label: string;
  value?: number;
  hint?: string;
  to: string;
  icon: LucideIcon;
}) {
  return (
    <Link
      to={to}
      className="group rounded-2xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-red-200 hover:shadow-md"
    >
      <div className="mb-4 flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600 transition group-hover:bg-red-600 group-hover:text-white">
        <Icon className="h-5 w-5" />
      </div>
      <p className="text-3xl font-semibold">{value ?? '—'}</p>
      <p className="mt-1 text-sm text-gray-500">{label}</p>
      {hint && <p className="mt-0.5 text-xs text-gray-400">{hint}</p>}
    </Link>
  );
}

function Section({
  title,
  action,
  children,
}: {
  title: string;
  action?: { label: string; to: string };
  children: ReactNode;
}) {
  return (
    <section className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
      <div className="mb-4 flex items-center justify-between gap-3">
        <h3 className="font-semibold text-gray-900">{title}</h3>
        {action && (
          <Link to={action.to} className="shrink-0 text-sm text-red-600 hover:underline">
            {action.label}
          </Link>
        )}
      </div>
      {children}
    </section>
  );
}

export default function HeadDashboard() {
  const { user } = useAuth();
  const [summary, setSummary] = useState<HeadDashboardSummary | null>(null);
  const [shift, setShift] = useState<MyShift | null>(null);
  const [shiftLoaded, setShiftLoaded] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;

    headDashboardService
      .summary()
      .then((res) => !cancelled && setSummary(res.data))
      .catch((err) => !cancelled && setError(getErrorMessage(err)));

    // Today's official (approved) shift. If this fails the rest of the page still works.
    const today = toIso(new Date());
    myScheduleService
      .get({ date_from: today, date_to: today })
      .then((res) => !cancelled && setShift(res.data.days[0]?.shift ?? null))
      .catch(() => undefined)
      .finally(() => !cancelled && setShiftLoaded(true));

    return () => {
      cancelled = true;
    };
  }, []);

  const attendance = summary?.attendance;
  const scope = summary ? [...summary.scope.departments, ...summary.scope.units] : [];
  const subtitle = summary?.employee
    ? [summary.employee.position, summary.employee.department, summary.employee.unit_section]
        .filter(Boolean)
        .join(' · ')
    : '';

  return (
    <div>
      <div className="mb-6 rounded-2xl bg-red-600 p-6 text-white">
        <h2 className="text-2xl font-semibold tracking-tight">Account Summary</h2>
        <p className="mt-1 text-sm text-red-100">Welcome back, {user?.full_name ?? user?.email}</p>
        {subtitle && <p className="mt-0.5 text-sm text-red-100">{subtitle}</p>}
        {summary && (
          <p className="mt-2 text-xs text-red-100">
            {scope.length ? `You head: ${scope.join(', ')}` : 'You are not assigned as head of a department or unit yet.'}
          </p>
        )}
      </div>

      {error && <p className="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}

      {summary && !summary.has_profile && (
        <p className="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Your Employment Details are not set up yet. Ask HR to set them up so your attendance, leave and overtime
          appear here.
        </p>
      )}

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard
          label="Leave to endorse"
          value={summary?.endorsements.leave}
          hint="From the department or unit you head"
          to="/head/leave-endorsements"
          icon={UserCheck}
        />
        <StatCard
          label="Overtime to endorse"
          value={summary?.endorsements.overtime}
          hint="From the department or unit you head"
          to="/head/overtime-endorsements"
          icon={UserCheck}
        />
        <StatCard
          label="My pending leave"
          value={summary?.leave.pending}
          hint={
            summary && summary.leave.cancellation_requests > 0
              ? `${summary.leave.cancellation_requests} cancellation requested`
              : undefined
          }
          to="/head/my-leave"
          icon={CalendarDays}
        />
        <StatCard label="My pending overtime" value={summary?.overtime.pending} to="/head/my-overtime" icon={Clock} />
      </div>

      <div className="mt-6 grid gap-4 lg:grid-cols-2">
        <Section title="Today" action={{ label: 'My schedule', to: '/head/my-schedule' }}>
          <div className="space-y-3">
            <div className="flex items-center justify-between gap-3 rounded-xl bg-gray-50 px-4 py-3">
              <div className="min-w-0">
                <p className="text-xs text-gray-500">Your shift</p>
                {!shiftLoaded ? (
                  <p className="text-sm text-gray-400">Loading...</p>
                ) : shift ? (
                  <p className="text-sm font-medium text-gray-900">
                    {shift.schedule_name} · {shift.time}
                  </p>
                ) : (
                  <p className="text-sm font-medium text-gray-900">Off today</p>
                )}
              </div>
              {shift && (
                <span className="shrink-0 rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-200">
                  {shift.shift}
                </span>
              )}
            </div>

            <div className="rounded-xl bg-gray-50 px-4 py-3">
              <div className="flex items-center justify-between gap-3">
                <p className="text-xs text-gray-500">Your attendance</p>
                {attendance && (
                  <span
                    className={`rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
                      statusStyles[attendance.status] ?? 'bg-gray-50 text-gray-600 ring-gray-200'
                    }`}
                  >
                    {statusLabels[attendance.status] ?? humanize(attendance.status)}
                  </span>
                )}
              </div>
              {!summary ? (
                <p className="text-sm text-gray-400">Loading...</p>
              ) : attendance ? (
                <>
                  <div className="mt-2 grid grid-cols-2 gap-3 text-sm">
                    <div>
                      <p className="text-xs text-gray-500">Time in</p>
                      <p className="font-medium text-gray-900">{attendance.time_in ?? '—'}</p>
                    </div>
                    <div>
                      <p className="text-xs text-gray-500">Time out</p>
                      <p className="font-medium text-gray-900">{attendance.time_out ?? '—'}</p>
                    </div>
                  </div>
                  {(attendance.late_minutes > 0 || attendance.undertime_minutes > 0) && (
                    <p className="mt-2 text-xs text-gray-500">
                      {attendance.late_minutes > 0 && `Late ${attendance.late_minutes} min`}
                      {attendance.late_minutes > 0 && attendance.undertime_minutes > 0 && ' · '}
                      {attendance.undertime_minutes > 0 && `Undertime ${attendance.undertime_minutes} min`}
                    </p>
                  )}
                </>
              ) : (
                <p className="text-sm font-medium text-gray-900">No time in recorded yet</p>
              )}
            </div>
          </div>
        </Section>

        <Section title="My leave credits" action={{ label: 'My leave', to: '/head/my-leave' }}>
          {!summary ? (
            <p className="text-sm text-gray-400">Loading...</p>
          ) : summary.leave.credits.length ? (
            <div className="grid grid-cols-3 gap-3 text-center">
              {summary.leave.credits.map((credit) => (
                <div key={credit.leave_type} className="rounded-xl bg-gray-50 p-3">
                  <p className="text-2xl font-semibold text-gray-900">{days(credit.remaining)}</p>
                  <p className="text-xs text-gray-500">{creditLabels[credit.leave_type]}</p>
                  <p className="mt-0.5 text-xs text-gray-400">{days(credit.used)} used</p>
                </div>
              ))}
            </div>
          ) : (
            <p className="text-sm text-gray-400">No leave credits recorded yet.</p>
          )}
          <p className="mt-3 text-xs text-gray-400">Days remaining.</p>
        </Section>
      </div>

      <div className="mt-6 grid gap-4 lg:grid-cols-2">
        <Section title="My schedule requests" action={{ label: 'Open', to: '/head/schedule-requests' }}>
          {summary ? (
            <>
              <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                {scheduleRows.map((row) => (
                  <div
                    key={row.key}
                    className={`rounded-xl p-3 text-center ${
                      row.key === 'rejected' && summary.schedules.rejected > 0 ? 'bg-red-50' : 'bg-gray-50'
                    }`}
                  >
                    <p
                      className={`text-2xl font-semibold ${
                        row.key === 'rejected' && summary.schedules.rejected > 0 ? 'text-red-700' : 'text-gray-900'
                      }`}
                    >
                      {summary.schedules[row.key] ?? 0}
                    </p>
                    <p className="text-xs text-gray-500">{row.label}</p>
                  </div>
                ))}
              </div>
              {summary.schedules.rejected > 0 && (
                <p className="mt-3 flex items-center gap-2 text-sm text-red-700">
                  <CalendarClock className="h-4 w-4 shrink-0" />
                  {summary.schedules.rejected === 1
                    ? '1 request was rejected. Edit it and submit it again.'
                    : `${summary.schedules.rejected} requests were rejected. Edit them and submit them again.`}
                </p>
              )}
            </>
          ) : (
            <p className="text-sm text-gray-400">Loading...</p>
          )}
        </Section>

        <Section title="Latest announcements" action={{ label: 'View all', to: '/head/announcements' }}>
          {summary ? (
            summary.announcements.length ? (
              <ul className="divide-y divide-gray-100">
                {summary.announcements.map((item) => (
                  <li key={item.id} className="flex items-start gap-3 py-2.5 text-sm">
                    <Megaphone className="mt-0.5 h-4 w-4 shrink-0 text-gray-400" />
                    <div className="min-w-0 flex-1">
                      <p className="truncate font-medium text-gray-900">{item.title}</p>
                      <p className="truncate text-xs text-gray-500">{item.posted_by ?? 'Unknown'}</p>
                    </div>
                    {item.posted_at && (
                      <time className="shrink-0 text-xs text-gray-400" dateTime={item.posted_at}>
                        {new Date(item.posted_at).toLocaleDateString('en-PH', {
                          year: 'numeric',
                          month: 'short',
                          day: 'numeric',
                        })}
                      </time>
                    )}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="flex items-center gap-2 text-sm text-gray-400">
                <Megaphone className="h-4 w-4" />
                No announcements yet.
              </p>
            )
          ) : (
            <p className="text-sm text-gray-400">Loading...</p>
          )}
        </Section>
      </div>
    </div>
  );
}