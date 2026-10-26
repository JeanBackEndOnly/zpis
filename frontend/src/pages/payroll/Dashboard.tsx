import { CalendarCheck, CalendarDays, Clock, Hourglass, type LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../features/auth/useAuth';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { employeeDashboardService } from '../../services/employee/dashboardService';
import type { EmployeeDashboardSummary } from '../../types/employee/dashboard';

function StatCard({
  label,
  value,
  to,
  icon: Icon,
}: {
  label: string;
  value?: number;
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
    </Link>
  );
}

/**
 * Payroll portal home (landing page after login).
 * Payroll staff are normal employees too, so this shows their own Account Summary.
 * The Payroll Dashboard (current period, totals, blockers) is built in step P11.
 */
export default function PayrollHome() {
  const { user } = useAuth();
  const [summary, setSummary] = useState<EmployeeDashboardSummary | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;

    employeeDashboardService
      .summary()
      .then((res) => !cancelled && setSummary(res.data))
      .catch((err) => !cancelled && setError(getErrorMessage(err)));

    return () => {
      cancelled = true;
    };
  }, []);

  const subtitle = summary?.employee
    ? [summary.employee.position, summary.employee.department, summary.employee.unit_section]
        .filter(Boolean)
        .join(' · ')
    : '';

  return (
    <div>
      <div className="mb-6 rounded-2xl bg-red-600 p-6 text-white">
        <h2 className="text-2xl font-semibold tracking-tight">Payroll Portal</h2>
        <p className="mt-1 text-sm text-red-100">Welcome back, {user?.full_name ?? user?.email}</p>
        {subtitle && <p className="mt-0.5 text-sm text-red-100">{subtitle}</p>}
      </div>

      {error && <p className="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}

      {summary && !summary.has_profile && (
        <p className="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
          Your Employment Details are not set up yet. Ask HR to set them up so your attendance, leave and overtime
          appear here.
        </p>
      )}

      <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">My account summary</h3>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label="Pending leave" value={summary?.leave.pending} to="/payroll/my-leave" icon={Hourglass} />
        <StatCard label="Approved leave" value={summary?.leave.approved} to="/payroll/my-leave" icon={CalendarCheck} />
        <StatCard label="Pending overtime" value={summary?.overtime.pending} to="/payroll/my-overtime" icon={Clock} />
        <StatCard
          label="Approved overtime"
          value={summary?.overtime.approved}
          to="/payroll/my-overtime"
          icon={CalendarDays}
        />
      </div>

      <p className="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white p-5 text-sm text-gray-500">
        The payroll tools (periods, run, pay profiles, adjustments, deductions, reports) are in the{' '}
        <span className="font-medium text-gray-700">Payroll</span> menu. They are switched on one by one as each
        payroll step is built.
      </p>
    </div>
  );
}