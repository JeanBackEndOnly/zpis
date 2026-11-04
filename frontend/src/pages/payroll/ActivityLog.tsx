import { ChevronDown, ChevronLeft, ChevronRight, Search } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import Badge from '../../components/Badge/Badge';
import Button from '../../components/Button/Button';
import EmployeePicker from '../../components/payroll/EmployeePicker';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatRange } from '../../lib/payrollPeriod';
import { payrollActivityLogService } from '../../services/payrollActivityLogService';
import type { ActivityLogFilterOptions, ActivityLogRow } from '../../types/payrollActivityLog';

const humanize = (value: string) => {
  const text = value.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
};

const roleLabel = (role: string | null) => (!role ? '' : role === 'hr' ? 'HR' : humanize(role));

const show = (value: unknown) => {
  if (value === null || value === undefined || value === '') return '—';
  if (typeof value === 'boolean') return value ? 'Yes' : 'No';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
};

function Detail({ row }: { row: ActivityLogRow }) {
  const keys = Array.from(new Set([...Object.keys(row.old_values), ...Object.keys(row.new_values)]));
  const hasOld = Object.keys(row.old_values).length > 0;
  const hasNew = Object.keys(row.new_values).length > 0;

  return (
    <div className="space-y-3 bg-gray-50 px-4 py-4 text-sm">
      <div className="grid gap-3 text-xs text-gray-500 sm:grid-cols-3">
        <p>
          Record:{' '}
          <span className="font-medium text-gray-700">
            {row.subject_type ?? '—'}
            {row.subject_name ? ` · ${row.subject_name}` : row.subject_id ? ` #${row.subject_id}` : ''}
          </span>
        </p>
        <p>
          IP address: <span className="font-medium text-gray-700">{row.ip_address ?? '—'}</span>
        </p>
        <p>
          Time: <span className="font-medium text-gray-700">{new Date(row.created_at).toLocaleString()}</span>
        </p>
      </div>

      {row.reason && (
        <p className="text-gray-700">
          <span className="font-medium">Reason:</span> {row.reason}
        </p>
      )}

      {keys.length > 0 ? (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[420px] text-left">
            <thead>
              <tr className="border-b border-gray-200 text-xs text-gray-500">
                <th className="py-1.5 pr-3 font-medium">Field</th>
                {hasOld && <th className="py-1.5 pr-3 font-medium">Old value</th>}
                {hasNew && <th className="py-1.5 font-medium">{hasOld ? 'New value' : 'Value'}</th>}
              </tr>
            </thead>
            <tbody>
              {keys.map((key) => (
                <tr key={key} className="border-b border-gray-100 last:border-0">
                  <td className="py-1.5 pr-3 text-gray-600">{humanize(key)}</td>
                  {hasOld && <td className="py-1.5 pr-3 text-gray-500 line-through">{show(row.old_values[key])}</td>}
                  {hasNew && <td className="py-1.5 font-medium text-gray-900">{show(row.new_values[key])}</td>}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        !row.reason && <p className="text-gray-400">No field changes were recorded for this entry.</p>
      )}
    </div>
  );
}

// A table row plus an optional full-width detail row under it
function FragmentRow({ children, open, detail }: { children: ReactNode; open: boolean; detail: ReactNode }) {
  return (
    <>
      <tr className="border-t border-gray-100 transition hover:bg-gray-50">{children}</tr>
      {open && (
        <tr className="border-t border-gray-100">
          <td colSpan={6} className="p-0">
            {detail}
          </td>
        </tr>
      )}
    </>
  );
}

// Payroll Activity Log (payroll step P12): payroll actions by period, employee, user and action.
// Payroll sees payroll events only. Admin sees everything on the Audit Log page.
export default function ActivityLog() {
  const toast = useToast();

  const [rows, setRows] = useState<ActivityLogRow[]>([]);
  const [options, setOptions] = useState<ActivityLogFilterOptions>({ periods: [], actions: [], users: [] });
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [openId, setOpenId] = useState<number | null>(null);

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [periodId, setPeriodId] = useState('');
  const [employee, setEmployee] = useState<{ id: number; label: string } | null>(null);
  const [userId, setUserId] = useState('');
  const [action, setAction] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [overrideOnly, setOverrideOnly] = useState(false);

  const invalidRange = dateFrom !== '' && dateTo !== '' && dateTo < dateFrom;

  useEffect(() => {
    if (invalidRange) return;

    let cancelled = false;
    setLoading(true);

    payrollActivityLogService
      .list({
        page,
        search: debouncedSearch || undefined,
        period_id: periodId ? Number(periodId) : undefined,
        employee_id: employee?.id,
        user_id: userId ? Number(userId) : undefined,
        action: action || undefined,
        override: overrideOnly ? 1 : undefined,
        date_from: dateFrom || undefined,
        date_to: dateTo || undefined,
      })
      .then((res) => {
        if (cancelled) return;
        setRows(res.data.data);
        setLastPage(res.data.last_page);
        setTotal(res.data.total);
        setOptions(res.filters);
        setOpenId(null);
      })
      .catch((err) => !cancelled && toast.error(getErrorMessage(err)))
      .finally(() => !cancelled && setLoading(false));

    return () => {
      cancelled = true;
    };
  }, [page, debouncedSearch, periodId, employee, userId, action, overrideOnly, dateFrom, dateTo, invalidRange, toast]);

  // Any filter change goes back to the first page
  const filter =
    <T,>(setter: (value: T) => void) =>
    (value: T) => {
      setter(value);
      setPage(1);
    };

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Payroll Activity Log</h2>
        <p className="text-sm text-gray-500">
          Every payroll action: rate and profile changes, adjustments, deductions, computations, approvals, payslip views
          and exports. {loading ? '' : `${total} entries`}
        </p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <div className="relative w-full max-w-xs flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <input
              className="input pl-9"
              placeholder="Search user or reason"
              value={search}
              onChange={(e) => filter(setSearch)(e.target.value)}
            />
          </div>

          <select
            aria-label="Period"
            className="input w-auto min-w-56"
            value={periodId}
            onChange={(e) => filter(setPeriodId)(e.target.value)}
          >
            <option value="">All periods</option>
            {options.periods.map((p) => (
              <option key={p.id} value={p.id}>
                {formatRange(p.period_start, p.period_end)} ({p.status})
              </option>
            ))}
          </select>

          <div className="w-64 text-xs text-gray-500">
            <span className="mb-1 block">Employee</span>
            <EmployeePicker value={employee} onChange={filter(setEmployee)} />
          </div>

          <select
            aria-label="User"
            className="input w-auto min-w-40"
            value={userId}
            onChange={(e) => filter(setUserId)(e.target.value)}
          >
            <option value="">All users</option>
            {options.users.map((u) => (
              <option key={u.id} value={u.id}>
                {u.name} ({roleLabel(u.role)})
              </option>
            ))}
          </select>

          <select
            aria-label="Action"
            className="input w-auto min-w-40"
            value={action}
            onChange={(e) => filter(setAction)(e.target.value)}
          >
            <option value="">All actions</option>
            {options.actions.map((a) => (
              <option key={a} value={a}>
                {humanize(a)}
              </option>
            ))}
          </select>

          <label className="text-xs text-gray-500">
            From
            <input
              type="date"
              className="input mt-1 w-auto"
              value={dateFrom}
              onChange={(e) => filter(setDateFrom)(e.target.value)}
            />
          </label>
          <label className="text-xs text-gray-500">
            To
            <input
              type="date"
              className="input mt-1 w-auto"
              value={dateTo}
              onChange={(e) => filter(setDateTo)(e.target.value)}
            />
          </label>

          <label className="flex items-center gap-2 pb-2 text-sm text-gray-600">
            <input
              type="checkbox"
              checked={overrideOnly}
              onChange={(e) => filter(setOverrideOnly)(e.target.checked)}
              className="h-4 w-4 rounded border-gray-300 text-red-600"
            />
            Admin overrides only
          </label>
        </div>

        {invalidRange && (
          <p className="border-b border-gray-100 bg-red-50 px-4 py-2 text-sm text-red-700">
            The end date must be on or after the start date.
          </p>
        )}

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">When</th>
                <th className="px-4 py-3">User</th>
                <th className="px-4 py-3">Action</th>
                <th className="px-4 py-3">Record</th>
                <th className="px-4 py-3">Reason</th>
                <th className="w-10 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                    Loading...
                  </td>
                </tr>
              ) : rows.length ? (
                rows.map((row) => {
                  const open = openId === row.id;

                  return (
                    <FragmentRow key={row.id} open={open} detail={<Detail row={row} />}>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                        {new Date(row.created_at).toLocaleString()}
                      </td>
                      <td className="px-4 py-3">
                        <p className="font-medium text-gray-900">{row.actor_name}</p>
                        <p className="text-xs text-gray-500">{roleLabel(row.actor_role)}</p>
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <Badge>{humanize(row.action)}</Badge>
                          {row.is_override && (
                            <span className="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20">
                              Admin override
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="max-w-xs px-4 py-3 text-gray-600 [overflow-wrap:anywhere]">
                        {row.subject_name ??
                          (row.subject_id ? `${row.subject_type ?? 'Record'} #${row.subject_id}` : '—')}
                      </td>
                      <td className="max-w-xs px-4 py-3 text-gray-600 [overflow-wrap:anywhere]">{row.reason ?? '—'}</td>
                      <td className="px-4 py-3">
                        <button
                          type="button"
                          aria-label={open ? 'Hide details' : 'Show details'}
                          aria-expanded={open}
                          onClick={() => setOpenId(open ? null : row.id)}
                          className="rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                        >
                          <ChevronDown className={`h-4 w-4 transition-transform ${open ? 'rotate-180' : ''}`} />
                        </button>
                      </td>
                    </FragmentRow>
                  );
                })
              ) : (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                    No payroll activity found.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {lastPage > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>
              Page {page} of {lastPage}
            </span>
            <div className="flex gap-2">
              <Button variant="secondary" disabled={page <= 1 || loading} onClick={() => setPage((p) => p - 1)}>
                <ChevronLeft className="h-4 w-4" />
                Prev
              </Button>
              <Button variant="secondary" disabled={page >= lastPage || loading} onClick={() => setPage((p) => p + 1)}>
                Next
                <ChevronRight className="h-4 w-4" />
              </Button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}