import { AlertTriangle, Banknote, Check, ChevronRight, FileText, Users, Wallet, type LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../components/Button/Button';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatDate, formatRange, statusTones } from '../../lib/payrollPeriod';
import { formatMoney } from '../../lib/payrollReport';
import { payrollDashboardService } from '../../services/payrollDashboardService';
import type { DashboardPeriod, PayrollDashboardData } from '../../types/payrollDashboard';

const blockerLabels: Record<string, string> = {
  pending_leave: 'Leave requests waiting for a decision',
  pending_overtime: 'Overtime requests waiting for a decision',
  missing_time_out: 'Days with a time in but no time out',
  edited_logs: 'Attendance logs edited by HR',
};

const humanize = (value: string) => {
  const text = value.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
};

// What Payroll does next, by the status of the period
function nextStep(period: DashboardPeriod): { text: string; to?: string; action?: string } {
  const here = `/payroll/periods/${period.id}`;

  switch (period.status) {
    case 'Draft':
      return { text: 'This period is still a draft. Open it to start the payroll run.', to: here, action: 'Open the period' };
    case 'Open':
      return {
        text: 'Process the attendance, clear the items that block the run, then compute.',
        to: '/payroll/attendance-summaries',
        action: 'Attendance summaries',
      };
    case 'Computed':
      return {
        text: period.rejection_remark
          ? 'Admin sent this run back. Fix what the remark asks for, recompute and submit again.'
          : 'The run is computed. Review the results and submit it to Admin for approval.',
        to: '/payroll/run',
        action: 'Payroll Run',
      };
    case 'Under Review':
      return { text: 'Waiting for Admin to approve the run.' };
    case 'Approved':
      return { text: 'Approved. Waiting for Admin to release the payroll.' };
    case 'Released':
      return {
        text: 'Released. Check the payslips, then close the period when everything is settled.',
        to: '/payroll/all-payslips',
        action: 'All Payslips',
      };
    default:
      return { text: 'This period is closed.' };
  }
}

function StatCard({
  label,
  value,
  note,
  icon: Icon,
}: {
  label: string;
  value: string;
  note?: string;
  icon: LucideIcon;
}) {
  return (
    <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
      <div className="mb-4 flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
        <Icon className="h-5 w-5" />
      </div>
      <p className="text-2xl font-semibold tabular-nums text-gray-900">{value}</p>
      <p className="mt-1 text-sm text-gray-500">{label}</p>
      {note && <p className="mt-0.5 text-xs text-gray-400">{note}</p>}
    </div>
  );
}

function StatusBadge({ status }: { status: string }) {
  return (
    <span
      className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
        statusTones[status] ?? 'bg-gray-100 text-gray-700 ring-gray-500/20'
      }`}
    >
      {status}
    </span>
  );
}

// Payroll Dashboard (payroll step P11): the opening view of the Payroll group.
// Current period and status, headcount, total gross / deductions / net, the items that block the run,
// and the recent runs. Read only: every action is done on its own screen.
export default function PayrollDashboard() {
  const toast = useToast();

  const [periodId, setPeriodId] = useState('');
  const [data, setData] = useState<PayrollDashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);

    payrollDashboardService
      .show(periodId ? Number(periodId) : undefined)
      .then((res) => {
        if (!cancelled) setData(res.data);
      })
      .catch((err) => {
        if (!cancelled) toast.error(getErrorMessage(err));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [periodId, reload, toast]);

  const period = data?.period ?? null;
  const step = period ? nextStep(period) : null;
  const readiness = data?.readiness ?? null;
  const running = data?.progress && ['queued', 'running'].includes(data.progress.status) ? data.progress : null;

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Payroll Dashboard</h2>
          <p className="text-sm text-gray-500">
            Where the payroll stands: the current period, the totals and what still blocks the run.
          </p>
        </div>

        <div className="flex items-end gap-2">
          <label className="text-xs text-gray-500">
            Period
            <select
              className="input mt-1 w-auto min-w-64"
              value={periodId || String(period?.id ?? '')}
              onChange={(e) => setPeriodId(e.target.value)}
              disabled={!data || data.periods.length === 0}
            >
              {(data?.periods ?? []).length === 0 && <option value="">No payroll period yet</option>}
              {(data?.periods ?? []).map((p) => (
                <option key={p.id} value={p.id}>
                  {formatRange(p.period_start, p.period_end)} ({p.status})
                </option>
              ))}
            </select>
          </label>
          <Button variant="secondary" loading={loading && !!data} onClick={() => setReload((n) => n + 1)}>
            Refresh
          </Button>
        </div>
      </div>

      {loading && !data ? (
        <p className="rounded-2xl border border-gray-200 bg-white p-10 text-center text-sm text-gray-400">
          Loading...
        </p>
      ) : !period ? (
        <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
          There is no payroll period yet.{' '}
          <Link to="/payroll/periods" className="font-medium text-red-700 hover:underline">
            Create the periods
          </Link>{' '}
          to start.
        </div>
      ) : (
        <>
          {/* Current period */}
          <div className="mb-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <div className="flex flex-wrap items-center gap-3">
              <h3 className="text-lg font-semibold text-gray-900">{formatRange(period.period_start, period.period_end)}</h3>
              <StatusBadge status={period.status} />
              {period.pay_date && <span className="text-sm text-gray-500">Pay date {formatDate(period.pay_date)}</span>}
            </div>

            {period.rejection_remark && (
              <p className="mt-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <span className="font-medium">Admin&apos;s remark:</span> {period.rejection_remark}
              </p>
            )}

            {step && (
              <div className="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm text-gray-600">
                <p>{step.text}</p>
                {step.to && step.action && (
                  <Link
                    to={step.to}
                    className="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 font-medium text-gray-700 transition hover:bg-gray-50"
                  >
                    {step.action}
                    <ChevronRight className="h-4 w-4" />
                  </Link>
                )}
              </div>
            )}

            {running && (
              <div className="mt-4">
                <div className="mb-1 flex justify-between text-xs text-gray-500">
                  <span>{running.message}</span>
                  <span>
                    {running.done} of {running.total}
                  </span>
                </div>
                <div className="h-2 overflow-hidden rounded-full bg-gray-100">
                  <div className="h-full rounded-full bg-red-600 transition-all" style={{ width: `${running.percent}%` }} />
                </div>
              </div>
            )}
          </div>

          {/* Headcount and totals */}
          {data?.totals && data.headcount ? (
            <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <StatCard
                label="Employees in this run"
                value={String(data.headcount.paid)}
                note={[
                  `${data.headcount.expected} expected`,
                  data.headcount.held ? `${data.headcount.held} on hold` : '',
                  data.headcount.not_computed ? `${data.headcount.not_computed} not computed` : '',
                ]
                  .filter(Boolean)
                  .join(' · ')}
                icon={Users}
              />
              <StatCard label="Total gross pay" value={formatMoney(data.totals.gross)} icon={Banknote} />
              <StatCard label="Total deductions" value={formatMoney(data.totals.deductions)} icon={FileText} />
              <StatCard
                label="Total net pay"
                value={formatMoney(data.totals.net)}
                note={`Employer share ${formatMoney(data.totals.employer_share)}`}
                icon={Wallet}
              />
            </div>
          ) : (
            <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <StatCard
                label="Employees expected"
                value={String(data?.headcount?.expected ?? 0)}
                note={`${data?.attendance_processed ?? 0} with attendance processed`}
                icon={Users}
              />
              <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-5 text-sm text-gray-500 sm:col-span-2 lg:col-span-3">
                Nothing is computed for this period yet, so there are no totals. They appear after the run is computed.
              </div>
            </div>
          )}

          {/* Items blocking the run */}
          {readiness && (
            <div className="mb-4 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-4">
                <div className="flex items-center gap-2">
                  {readiness.ready ? (
                    <Check className="h-5 w-5 text-emerald-600" />
                  ) : (
                    <AlertTriangle className="h-5 w-5 text-amber-600" />
                  )}
                  <h3 className="font-semibold text-gray-900">
                    {readiness.ready ? 'Ready to compute' : 'Items blocking the run'}
                  </h3>
                </div>
                <p className="text-xs text-gray-500">
                  {readiness.employees_checked} employees checked · {readiness.blocking} blocking · {readiness.warnings}{' '}
                  warning{readiness.warnings === 1 ? '' : 's'}
                </p>
              </div>

              {readiness.blockers.length === 0 ? (
                <p className="px-5 py-6 text-sm text-gray-500">Nothing blocks the run. Everyone has what payroll needs.</p>
              ) : (
                <ul className="divide-y divide-gray-100">
                  {readiness.blockers.map((b) => (
                    <li key={`${b.code}-${b.severity}`} className="flex items-start justify-between gap-4 px-5 py-3 text-sm">
                      <div>
                        <p className="font-medium text-gray-900">{blockerLabels[b.code] ?? humanize(b.code)}</p>
                        <p className="text-xs text-gray-500">{b.sample}</p>
                      </div>
                      <div className="flex shrink-0 items-center gap-2">
                        <span
                          className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${
                            b.severity === 'blocking'
                              ? 'bg-red-50 text-red-700 ring-red-600/20'
                              : 'bg-amber-50 text-amber-700 ring-amber-600/20'
                          }`}
                        >
                          {b.severity === 'blocking' ? 'Blocking' : 'Warning'}
                        </span>
                        <span className="w-10 text-right tabular-nums text-gray-700">{b.count}</span>
                      </div>
                    </li>
                  ))}
                </ul>
              )}

              {readiness.employees.length > 0 && (
                <div className="border-t border-gray-100 bg-gray-50 px-5 py-3">
                  <p className="mb-2 text-xs font-medium text-gray-500">Employees to fix first</p>
                  <ul className="space-y-1 text-sm text-gray-700">
                    {readiness.employees.map((e) => (
                      <li key={e.employee_id}>
                        <span className="font-medium">{e.full_name}</span>
                        <span className="text-gray-400"> ({e.employment_id ?? 'no ID'})</span> · {e.messages.join(' ')}
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          )}
        </>
      )}

      {/* Recent runs */}
      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="border-b border-gray-100 px-5 py-4">
          <h3 className="font-semibold text-gray-900">Recent runs</h3>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Period</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Employees</th>
                <th className="px-4 py-3 text-right">Gross</th>
                <th className="px-4 py-3 text-right">Net</th>
                <th className="px-4 py-3">Submitted by</th>
                <th className="px-4 py-3">Approved by</th>
                <th className="w-10 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {(data?.recent_runs ?? []).length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">
                    {loading ? 'Loading...' : 'No payroll run yet.'}
                  </td>
                </tr>
              ) : (
                data?.recent_runs.map((run) => (
                  <tr key={run.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="whitespace-nowrap px-4 py-3 font-medium text-gray-900">
                      {formatRange(run.period_start, run.period_end)}
                    </td>
                    <td className="px-4 py-3">
                      <StatusBadge status={run.status} />
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums text-gray-700">{run.total_employees ?? '—'}</td>
                    <td className="px-4 py-3 text-right tabular-nums text-gray-700">{formatMoney(run.total_gross)}</td>
                    <td className="px-4 py-3 text-right tabular-nums text-gray-700">{formatMoney(run.total_net)}</td>
                    <td className="px-4 py-3 text-gray-600">{run.submitted_by ?? '—'}</td>
                    <td className="px-4 py-3 text-gray-600">{run.approved_by ?? '—'}</td>
                    <td className="px-4 py-3">
                      <Link
                        to={`/payroll/periods/${run.id}`}
                        aria-label="Open period"
                        className="inline-flex rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                      >
                        <ChevronRight className="h-4 w-4" />
                      </Link>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}