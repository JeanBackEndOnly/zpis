import {
  Briefcase,
  Building2,
  CalendarClock,
  CalendarDays,
  ClipboardList,
  Clock,
  Network,
  Users,
  type LucideIcon,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../features/auth/useAuth';
import { toIso } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { hrDashboardService } from '../../services/hr/dashboardService';
import { myScheduleService } from '../../services/hr/myScheduleService';
import type { HrDashboardSummary } from '../../types/hr/dashboard';
import type { MyShift } from '../../types/hr/schedule';

const roleLabels: Record<string, string> = {
  admin: 'Admin',
  hr: 'HR',
  payroll: 'Payroll',
  head: 'Head',
  employee: 'Employee',
};

const statusLabels: Record<string, string> = {
  present: 'Present',
  late: 'Late',
  leave: 'On leave',
  absent: 'Absent',
  undertime: 'Undertime',
};

const humanize = (value: string) => {
  const text = value.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
};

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

// A horizontal bar: value out of total
function Bar({ label, value, total }: { label: string; value: number; total: number }) {
  const percent = total > 0 ? Math.round((value / total) * 100) : 0;

  return (
    <div>
      <div className="mb-1 flex items-center justify-between text-sm">
        <span className="text-gray-600">{label}</span>
        <span className="font-medium text-gray-900">{value}</span>
      </div>
      <div className="h-2 overflow-hidden rounded-full bg-gray-100">
        <div className="h-full rounded-full bg-red-500" style={{ width: `${percent}%` }} />
      </div>
    </div>
  );
}

export default function HrDashboard() {
  const { user } = useAuth();
  const [summary, setSummary] = useState<HrDashboardSummary | null>(null);
  const [error, setError] = useState('');
  const [shift, setShift] = useState<MyShift | null>(null);
  const [hasProfile, setHasProfile] = useState(true);
  const [shiftLoaded, setShiftLoaded] = useState(false);

  useEffect(() => {
    let cancelled = false;
    hrDashboardService
      .summary()
      .then((res) => !cancelled && setSummary(res.data))
      .catch((err) => !cancelled && setError(getErrorMessage(err)));

    // Today's official (approved) shift. If this fails the rest of the page still works.
    const today = toIso(new Date());
    myScheduleService
      .get({ date_from: today, date_to: today })
      .then((res) => {
        if (cancelled) return;
        setShift(res.data.days[0]?.shift ?? null);
        setHasProfile(res.data.has_profile);
      })
      .catch(() => undefined)
      .finally(() => !cancelled && setShiftLoaded(true));

    return () => {
      cancelled = true;
    };
  }, []);

  const attendance = summary?.attendance;
  const roles = summary ? Object.entries(summary.accounts.by_role) : [];

  return (
    <div>
      <div className="mb-6 rounded-2xl bg-red-600 p-6 text-white">
        <h2 className="text-2xl font-semibold tracking-tight">Systems Summary for HR</h2>
        <p className="mt-1 text-sm text-red-100">Welcome back, {user?.full_name ?? user?.email}</p>
      </div>

      {error && <p className="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}

      <section className="mb-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <div className="mb-4 flex items-center justify-between gap-3">
          <h3 className="flex items-center gap-2 font-semibold text-gray-900">
            <CalendarClock className="h-4 w-4 text-gray-400" />
            My schedule today
          </h3>
          <Link to="/hr/my-schedule" className="shrink-0 text-sm text-red-600 hover:underline">
            My schedule
          </Link>
        </div>

        <div className="flex items-center justify-between gap-3 rounded-xl bg-gray-50 px-4 py-3">
          <div className="min-w-0">
            <p className="text-xs text-gray-500">
              {new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' })}
            </p>
            {!shiftLoaded ? (
              <p className="text-sm text-gray-400">Loading...</p>
            ) : !hasProfile ? (
              <p className="text-sm font-medium text-gray-900">
                Employment Details not saved yet. Complete them in Account Settings to see your schedule.
              </p>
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
      </section>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard
          label="Active accounts"
          value={summary?.accounts.active}
          hint={summary ? `${summary.accounts.total} total (Employee, Head, Payroll)` : undefined}
          to="/hr/accounts"
          icon={Users}
        />
        <StatCard
          label="Leave requests to review"
          value={summary?.leave.pending}
          hint={summary ? `${summary.leave.cancellation_requests} cancellation requests` : undefined}
          to="/hr/leave-management"
          icon={CalendarDays}
        />
        <StatCard label="Overtime requests to review" value={summary?.overtime.pending} to="/hr/overtime" icon={Clock} />
        <StatCard
          label="Schedule requests to review"
          value={summary?.schedules.awaiting_review}
          to="/hr/schedule-requests"
          icon={CalendarClock}
        />
      </div>

      <div className="mt-6 grid gap-4 lg:grid-cols-2">
        <section className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
          <h3 className="mb-4 font-semibold text-gray-900">Accounts you manage</h3>
          <div className="space-y-3">
            {summary ? (
              roles.map(([role, count]) => (
                <Bar key={role} label={roleLabels[role] ?? humanize(role)} value={count} total={summary.accounts.total} />
              ))
            ) : (
              <p className="text-sm text-gray-400">Loading...</p>
            )}
          </div>
        </section>

        <section className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
          <div className="mb-4 flex items-center justify-between">
            <h3 className="font-semibold text-gray-900">Today&apos;s attendance</h3>
            <Link to="/hr/attendance" className="text-sm text-red-600 hover:underline">View logs</Link>
          </div>

          {attendance ? (
            <>
              <div className="mb-4 grid grid-cols-3 gap-3 text-center">
                <div className="rounded-xl bg-gray-50 p-3">
                  <p className="text-2xl font-semibold">{attendance.active_employees}</p>
                  <p className="text-xs text-gray-500">Active employees</p>
                </div>
                <div className="rounded-xl bg-green-50 p-3">
                  <p className="text-2xl font-semibold text-green-700">{attendance.timed_in}</p>
                  <p className="text-xs text-gray-500">Timed in</p>
                </div>
                <div className="rounded-xl bg-amber-50 p-3">
                  <p className="text-2xl font-semibold text-amber-700">{attendance.not_timed_in}</p>
                  <p className="text-xs text-gray-500">Not yet in</p>
                </div>
              </div>

              <div className="space-y-3">
                {Object.entries(attendance.by_status).map(([status, count]) => (
                  <Bar
                    key={status}
                    label={statusLabels[status] ?? humanize(status)}
                    value={count}
                    total={attendance.active_employees}
                  />
                ))}
              </div>
            </>
          ) : (
            <p className="text-sm text-gray-400">Loading...</p>
          )}
        </section>
      </div>

      <div className="mt-6 grid gap-4 lg:grid-cols-3">
        <section className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm lg:col-span-1">
          <h3 className="mb-4 font-semibold text-gray-900">Organization</h3>
          <div className="grid grid-cols-3 gap-3 text-center">
            {[
              { label: 'Departments', to: '/hr/departments', icon: Building2, value: summary?.organization.departments },
              { label: 'Unit sections', to: '/hr/unit-sections', icon: Network, value: summary?.organization.unit_sections },
              { label: 'Positions', to: '/hr/positions', icon: Briefcase, value: summary?.organization.positions },
            ].map((item) => (
              <Link
                key={item.to}
                to={item.to}
                className="rounded-xl bg-gray-50 p-3 transition hover:bg-red-50"
              >
                <item.icon className="mx-auto mb-1 h-4 w-4 text-red-600" />
                <p className="text-xl font-semibold">{item.value ?? '—'}</p>
                <p className="text-xs text-gray-500">{item.label}</p>
              </Link>
            ))}
          </div>
        </section>

        <section className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm lg:col-span-2">
          <div className="mb-4 flex items-center justify-between">
            <h3 className="flex items-center gap-2 font-semibold text-gray-900">
              <ClipboardList className="h-4 w-4 text-gray-400" />
              Recent activity
            </h3>
            <Link to="/hr/user-logs" className="text-sm text-red-600 hover:underline">View all</Link>
          </div>

          {summary ? (
            summary.recent_activity.length ? (
              <ul className="divide-y divide-gray-100">
                {summary.recent_activity.map((entry) => (
                  <li key={entry.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                    <span className="min-w-0 truncate text-gray-700">
                      <span className="font-medium text-gray-900">{entry.actor_name}</span>{' '}
                      {humanize(entry.action).toLowerCase()} · {humanize(entry.module)}
                    </span>
                    <time className="shrink-0 text-xs text-gray-400" dateTime={entry.created_at}>
                      {new Date(entry.created_at).toLocaleString()}
                    </time>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-gray-400">No activity recorded yet.</p>
            )
          ) : (
            <p className="text-sm text-gray-400">Loading...</p>
          )}
        </section>
      </div>
    </div>
  );
}