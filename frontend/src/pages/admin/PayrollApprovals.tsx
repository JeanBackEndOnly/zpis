import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../components/Button/Button';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatRange, statusTones } from '../../lib/payrollPeriod';
import { formatMoney } from '../../lib/payrollReport';
import { payrollApprovalService } from '../../services/payrollApprovalService';
import type { ApprovalScope, ApprovalSummary } from '../../types/payrollRun';

const scopes: { key: ApprovalScope; label: string; empty: string }[] = [
  { key: 'waiting', label: 'Waiting', empty: 'No payroll run is waiting for you.' },
  { key: 'released', label: 'Released', empty: 'No payroll has been released yet.' },
  { key: 'all', label: 'All', empty: 'No payroll run yet.' },
];

// Payroll Approvals (payroll step A4, Admin): payroll runs waiting for approval, and the released ones.
export default function PayrollApprovals() {
  const toast = useToast();

  const [scope, setScope] = useState<ApprovalScope>('waiting');
  const [runs, setRuns] = useState<ApprovalSummary[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);

    payrollApprovalService
      .list(scope)
      .then((res) => !cancelled && setRuns(res.data))
      .catch((err) => !cancelled && toast.error(getErrorMessage(err)))
      .finally(() => !cancelled && setLoading(false));

    return () => {
      cancelled = true;
    };
  }, [scope, toast]);

  const empty = scopes.find((s) => s.key === scope)?.empty;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Payroll Approvals</h2>
        <p className="text-sm text-gray-500">
          Review the runs Payroll submitted, then approve or reject them. Release publishes the payslips.
        </p>
      </div>

      <div className="mb-4 flex gap-2">
        {scopes.map((s) => (
          <Button key={s.key} variant={scope === s.key ? 'primary' : 'secondary'} onClick={() => setScope(s.key)}>
            {s.label}
          </Button>
        ))}
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Period</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Employees</th>
                <th className="px-4 py-3 text-right">Gross</th>
                <th className="px-4 py-3 text-right">Net</th>
                <th className="px-4 py-3">Prepared by</th>
                <th className="px-4 py-3">Submitted</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">
                    Loading...
                  </td>
                </tr>
              ) : runs.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">
                    {empty}
                  </td>
                </tr>
              ) : (
                runs.map((run) => (
                  <tr key={run.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="whitespace-nowrap px-4 py-3 font-medium text-gray-900">
                      {formatRange(run.period_start, run.period_end)}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
                          statusTones[run.status] ?? ''
                        }`}
                      >
                        {run.status}
                      </span>
                      {run.blocked_reason && <p className="mt-1 max-w-56 text-xs text-amber-700">{run.blocked_reason}</p>}
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums">{run.total_employees ?? '—'}</td>
                    <td className="px-4 py-3 text-right tabular-nums">{formatMoney(run.total_gross)}</td>
                    <td className="px-4 py-3 text-right tabular-nums">{formatMoney(run.total_net)}</td>
                    <td className="px-4 py-3 text-gray-600">{run.prepared_by ?? '—'}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                      {run.submitted_at ? new Date(run.submitted_at).toLocaleDateString() : '—'}
                      {run.submitted_by && <p className="text-xs text-gray-400">{run.submitted_by}</p>}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Link
                        to={`/admin/payroll-approvals/${run.id}`}
                        className="inline-flex rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
                      >
                        {run.can.approve || run.can.release ? 'Review' : 'View'}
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