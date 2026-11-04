import { useEffect, useState } from 'react';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatRange } from '../../lib/payrollPeriod';
import { formatMoney } from '../../lib/payrollReport';
import type { ApiResponse } from '../../types/api';
import type { RunBreakdown, RunLine } from '../../types/payrollRun';

interface Props {
  detailId: number;
  /** Payroll and Admin use different routes, so the page passes the loader */
  load: (detailId: number) => Promise<ApiResponse<RunBreakdown>>;
  onClose: () => void;
}

const humanize = (value: string) => {
  const text = value.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
};

function Lines({ title, lines }: { title: string; lines: RunLine[] }) {
  if (lines.length === 0) return null;

  return (
    <div>
      <h4 className="mb-1 text-sm font-semibold text-gray-900">{title}</h4>
      <table className="w-full text-left text-sm">
        <tbody>
          {lines.map((line) => (
            <tr key={line.id} className="border-b border-gray-100 last:border-0">
              <td className="py-1.5 pr-3 text-gray-700">
                {line.description}
                {line.quantity !== null && line.rate !== null && (
                  <span className="ml-2 text-xs text-gray-400">
                    {line.quantity} × {formatMoney(line.rate)}
                  </span>
                )}
              </td>
              <td className="py-1.5 text-right tabular-nums text-gray-900">{formatMoney(line.amount)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** One employee's full breakdown of a payroll result: every figure of the payslip, the flags and the attendance used. */
export default function PayrollBreakdownModal({ detailId, load, onClose }: Props) {
  const toast = useToast();
  const [data, setData] = useState<RunBreakdown | null>(null);

  useEffect(() => {
    let cancelled = false;

    load(detailId)
      .then((res) => !cancelled && setData(res.data))
      .catch((err) => {
        if (cancelled) return;
        toast.error(getErrorMessage(err));
        onClose();
      });

    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [detailId]);

  const attendance = data?.used.attendance ?? null;

  return (
    <Modal open title="Payroll breakdown" size="lg" onClose={onClose}>
      {!data ? (
        <p className="py-10 text-center text-sm text-gray-400">Loading...</p>
      ) : (
        <div className="space-y-5">
          <div>
            <p className="text-base font-semibold text-gray-900">{data.summary.full_name}</p>
            <p className="text-sm text-gray-500">
              {data.summary.employment_id ?? 'No ID'}
              {data.position ? ` · ${data.position}` : ''}
              {data.summary.department ? ` · ${data.summary.department}` : ''} · {data.summary.salary_type}
            </p>
            <p className="text-xs text-gray-400">
              {formatRange(data.period.period_start, data.period.period_end)} ({data.period.status})
            </p>
          </div>

          {data.summary.flags.length > 0 && (
            <ul className="space-y-1 rounded-lg bg-amber-50 px-4 py-3 text-sm">
              {data.summary.flags.map((f) => (
                <li
                  key={f.code}
                  className={f.severity === 'error' ? 'text-red-700' : f.severity === 'info' ? 'text-gray-600' : 'text-amber-800'}
                >
                  {f.message}
                </li>
              ))}
            </ul>
          )}

          <Lines title="Earnings" lines={data.earnings} />
          <Lines title="Deductions" lines={data.deductions} />

          <div className="space-y-1 rounded-xl bg-gray-50 px-4 py-3 text-sm">
            <div className="flex justify-between">
              <span className="text-gray-600">Total earnings</span>
              <span className="tabular-nums">{formatMoney(data.totals.total_earnings)}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-gray-600">Total deductions</span>
              <span className="tabular-nums">{formatMoney(data.totals.total_deductions)}</span>
            </div>
            <div className="flex justify-between border-t border-gray-200 pt-1 font-semibold text-gray-900">
              <span>Net pay</span>
              <span className="tabular-nums">{formatMoney(data.totals.net_pay)}</span>
            </div>
            {Number(data.totals.carried_over) > 0 && (
              <div className="flex justify-between text-amber-700">
                <span>Carried over to the next period</span>
                <span className="tabular-nums">{formatMoney(data.totals.carried_over)}</span>
              </div>
            )}
          </div>

          <Lines title="Employer share (not deducted from the employee)" lines={data.employer} />

          {attendance && (
            <div>
              <h4 className="mb-1 text-sm font-semibold text-gray-900">Attendance used</h4>
              <dl className="grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-3">
                {Object.entries(attendance)
                  .filter(([, value]) => typeof value === 'number' || typeof value === 'string')
                  .map(([key, value]) => (
                    <div key={key} className="flex justify-between gap-2 border-b border-gray-100 py-1">
                      <dt className="text-gray-500">{humanize(key)}</dt>
                      <dd className="tabular-nums text-gray-900">{String(value)}</dd>
                    </div>
                  ))}
              </dl>
            </div>
          )}
        </div>
      )}
    </Modal>
  );
}