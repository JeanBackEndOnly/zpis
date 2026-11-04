import { ChevronLeft, ChevronRight } from 'lucide-react';
import Button from '../Button/Button';
import { formatMoney } from '../../lib/payrollReport';
import type { RunComparison, RunDifference, RunRow, RunTotals } from '../../types/payrollRun';

const signed = (value: string) => (Number(value) > 0 ? '+' : '') + formatMoney(value);

function Difference({ diff }: { diff: RunDifference | undefined }) {
  if (!diff) return null;

  return (
    <p className="mt-0.5 text-xs text-gray-400">
      {signed(diff.amount)}
      {diff.percent !== null && ` (${diff.percent > 0 ? '+' : ''}${diff.percent}%)`} vs previous
    </p>
  );
}

/** Totals of the run, with the change from the previous period. Held employees are not counted. */
export function RunTotalsCards({
  totals,
  comparison,
}: {
  totals: RunTotals;
  comparison: RunComparison | null;
}) {
  const diff = comparison?.difference;

  const cards = [
    { label: 'Employees', value: String(totals.employees), note: diff ? `${diff.employees > 0 ? '+' : ''}${diff.employees} vs previous` : null },
    { label: 'Gross pay', value: formatMoney(totals.gross), diff: diff?.gross },
    { label: 'Total deductions', value: formatMoney(totals.deductions), diff: diff?.deductions },
    { label: 'Net pay', value: formatMoney(totals.net), diff: diff?.net },
  ];

  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      {cards.map((c) => (
        <div key={c.label} className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
          <p className="text-2xl font-semibold tabular-nums text-gray-900">{c.value}</p>
          <p className="mt-1 text-sm text-gray-500">{c.label}</p>
          {'diff' in c ? <Difference diff={c.diff} /> : c.note && <p className="mt-0.5 text-xs text-gray-400">{c.note}</p>}
        </div>
      ))}
    </div>
  );
}

interface TableProps {
  rows: RunRow[];
  loading: boolean;
  page: number;
  perPage: number;
  total: number;
  onPage: (page: number) => void;
  onView: (row: RunRow) => void;
  /** Payroll only: hold or release one employee from the run */
  onHold?: (row: RunRow) => void;
}

/** Per-employee results of a run, with exception flags and the change from the previous period. */
export function RunResultsTable({ rows, loading, page, perPage, total, onPage, onView, onHold }: TableProps) {
  const lastPage = Math.max(1, Math.ceil(total / perPage));

  return (
    <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm">
          <thead className="bg-gray-50 text-xs font-medium text-gray-500">
            <tr>
              <th className="px-4 py-3">Employee</th>
              <th className="px-4 py-3 text-right">Gross</th>
              <th className="px-4 py-3 text-right">Deductions</th>
              <th className="px-4 py-3 text-right">Net</th>
              <th className="px-4 py-3 text-right">Gross vs previous</th>
              <th className="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            {loading ? (
              <tr>
                <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                  Loading...
                </td>
              </tr>
            ) : rows.length === 0 ? (
              <tr>
                <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                  No results to show.
                </td>
              </tr>
            ) : (
              rows.map((row) => {
                const flags = row.flags.filter((f) => f.severity !== 'info');

                return (
                  <tr key={row.id} className={`border-t border-gray-100 align-top ${row.held ? 'bg-gray-50 text-gray-400' : ''}`}>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className={`font-medium ${row.held ? 'text-gray-500' : 'text-gray-900'}`}>{row.full_name}</span>
                        {row.held && (
                          <span className="rounded-full bg-gray-200 px-2 py-0.5 text-xs font-medium text-gray-600">On hold</span>
                        )}
                      </div>
                      <p className="text-xs text-gray-500">
                        {row.employment_id ?? 'No ID'} · {row.salary_type}
                        {row.department ? ` · ${row.department}` : ''}
                      </p>
                      {row.held && row.hold_reason && <p className="mt-1 text-xs text-gray-500">Reason: {row.hold_reason}</p>}
                      {flags.length > 0 && (
                        <ul className="mt-1 space-y-0.5">
                          {flags.slice(0, 3).map((f) => (
                            <li
                              key={f.code}
                              className={`text-xs ${f.severity === 'error' ? 'text-red-600' : 'text-amber-600'}`}
                            >
                              {f.message}
                            </li>
                          ))}
                          {flags.length > 3 && <li className="text-xs text-gray-400">+{flags.length - 3} more in the breakdown</li>}
                        </ul>
                      )}
                    </td>
                    <td className="px-4 py-3 text-right tabular-nums">{formatMoney(row.gross_pay)}</td>
                    <td className="px-4 py-3 text-right tabular-nums">{formatMoney(row.total_deductions)}</td>
                    <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(row.net_pay)}</td>
                    <td className="px-4 py-3 text-right tabular-nums">
                      {row.change_pct === null ? '—' : `${row.change_pct > 0 ? '+' : ''}${row.change_pct}%`}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">
                      <div className="flex justify-end gap-2">
                        <Button variant="secondary" className="px-3 py-1.5" onClick={() => onView(row)}>
                          Breakdown
                        </Button>
                        {onHold && (
                          <Button variant="secondary" className="px-3 py-1.5" onClick={() => onHold(row)}>
                            {row.held ? 'Release hold' : 'Hold'}
                          </Button>
                        )}
                      </div>
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {lastPage > 1 && (
        <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
          <span>
            Page {page} of {lastPage} · {total} employees
          </span>
          <div className="flex gap-2">
            <Button variant="secondary" disabled={page <= 1 || loading} onClick={() => onPage(page - 1)}>
              <ChevronLeft className="h-4 w-4" />
              Prev
            </Button>
            <Button variant="secondary" disabled={page >= lastPage || loading} onClick={() => onPage(page + 1)}>
              Next
              <ChevronRight className="h-4 w-4" />
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}