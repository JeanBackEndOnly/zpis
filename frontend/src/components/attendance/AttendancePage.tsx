import { ChevronLeft, ChevronRight, FileSpreadsheet, Pencil, RefreshCw, Search } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { attendanceStatusLabels, formatHours, formatMinutes, formatTime } from '../../lib/attendance';
import { formatDate, rangeFor, currentMonth, type RangeKey } from '../../lib/dateRange';
import { downloadOvertimeSummaryCsv } from '../../lib/downloadOvertimeSummary';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { fullName, initials } from '../../lib/leave';
import { departmentService } from '../../services/admin/departmentService';
import type { AttendanceUpdatePayload } from '../../services/hr/attendanceService';
import type { Department } from '../../types/admin/organization';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AttendanceEmployeeOption,
  AttendanceLog,
  AttendanceStatus,
  AttendanceSummary,
  Dtr,
  OvertimeSummary,
} from '../../types/attendance';
import AttendanceStatusBadge from '../admin/attendance/AttendanceStatusBadge';
import Button from '../Button/Button';
import AttendanceEditModal from './AttendanceEditModal';
import DtrActions from './DtrActions';

type View = 'logs' | 'dtr' | 'overtime';

// What the page needs from a service: the admin and HR services both fit.
// "update" exists only for HR (admin views attendance, HR edits it).
export interface AttendanceViewService {
  list: (
    params?: Record<string, string | number | undefined>,
  ) => Promise<ApiResponse<PaginatedResponse<AttendanceLog>> & { summary: AttendanceSummary }>;
  dtr: (params: { employee_id: number; date_from: string; date_to: string }) => Promise<ApiResponse<Dtr>>;
  overtimeSummary: (params: {
    date_from: string;
    date_to: string;
    department_id?: string | number;
    search?: string;
  }) => Promise<ApiResponse<OvertimeSummary>>;
  employees: (search?: string) => Promise<ApiResponse<AttendanceEmployeeOption[]>>;
  update?: (id: number, payload: AttendanceUpdatePayload) => Promise<ApiResponse<AttendanceLog>>;
}

const statuses = Object.keys(attendanceStatusLabels) as AttendanceStatus[];
const emptySummary: AttendanceSummary = { present: 0, late: 0, leave: 0, absent: 0, undertime: 0 };

// Column heading of a punch: the main label and, for the break punches, a small "(Break)" line under it
function PunchHead({ label, sub }: { label: string; sub?: string }) {
  return (
    <th className="whitespace-nowrap px-4 py-3">
      <span className="block">{label}</span>
      {sub && <span className="block text-[11px] font-normal text-gray-400">{sub}</span>}
    </th>
  );
}

// One punch of the day: the time and, when known, how it was recorded (fingerprint or face)
function PunchCell({ time, method }: { time: string | null; method?: string | null }) {
  return (
    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
      {formatTime(time)}
      {time && method && <span className="ml-1 text-xs text-gray-400">({method})</span>}
    </td>
  );
}

const rangeOptions: { key: RangeKey; label: string }[] = [
  { key: 'first', label: '1st – 15th' },
  { key: 'second', label: '16th – end of month' },
  { key: 'month', label: 'Whole month' },
  { key: 'custom', label: 'Custom range' },
];

/* ------------------------------------------------------------------ */
/* Attendance logs                                                     */
/* ------------------------------------------------------------------ */
function Logs({ service }: { service: AttendanceViewService }) {
  const toast = useToast();
  const canEdit = typeof service.update === 'function';

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [status, setStatus] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  const [departments, setDepartments] = useState<Department[]>([]);
  const [data, setData] = useState<PaginatedResponse<AttendanceLog> | null>(null);
  const [summary, setSummary] = useState<AttendanceSummary>(emptySummary);
  const [loading, setLoading] = useState(true);
  const [editing, setEditing] = useState<AttendanceLog | null>(null);

  const dateReady = !!dateFrom && !!dateTo && dateFrom <= dateTo;

  const filters = useMemo(
    () => ({
      attendance_status: status || undefined,
      department_id: departmentId || undefined,
      search: debouncedSearch || undefined,
      date_from: dateReady ? dateFrom : undefined,
      date_to: dateReady ? dateTo : undefined,
    }),
    [status, departmentId, debouncedSearch, dateReady, dateFrom, dateTo],
  );

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await service.list({ page, ...filters });
      setData(res.data);
      setSummary(res.summary);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, filters, service, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function handleSave(id: number, payload: AttendanceUpdatePayload) {
    if (!service.update) return;
    const res = await service.update(id, payload);
    toast.success(res.message);
    setEditing(null);
    await load();
  }

  useEffect(() => {
    departmentService
      .list({ per_page: 100 })
      .then((res) => setDepartments(res.data.data))
      .catch(() => setDepartments([]));
  }, []);

  return (
    <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
      <div className="flex flex-wrap gap-2 border-b border-gray-100 p-4">
        {statuses.map((s) => (
          <button
            key={s}
            type="button"
            onClick={() => {
              setStatus(status === s ? '' : s);
              setPage(1);
            }}
            className={`flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium transition ${
              status === s ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
            }`}
          >
            {attendanceStatusLabels[s]}
            <span className={`rounded-full px-1.5 text-xs ${status === s ? 'bg-white/20 text-white' : 'bg-white text-gray-500'}`}>
              {summary[s]}
            </span>
          </button>
        ))}
        <Button
          variant="secondary"
          className="ml-auto"
          onClick={() => void load()}
          disabled={loading}
          aria-label="Refresh attendance logs"
        >
          <RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
          Refresh
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-3 border-b border-gray-100 p-4 sm:grid-cols-2 lg:grid-cols-3">
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input
            className="input pl-9"
            placeholder="Search name or employee ID"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
        </div>
        <select
          className="input"
          aria-label="Department"
          value={departmentId}
          onChange={(e) => {
            setDepartmentId(e.target.value);
            setPage(1);
          }}
        >
          <option value="">All departments</option>
          {departments.map((d) => (
            <option key={d.id} value={d.id}>{d.department_name}</option>
          ))}
        </select>
        <div className="flex items-center gap-2">
          <input
            type="date"
            className="input"
            aria-label="From date"
            value={dateFrom}
            onChange={(e) => {
              setDateFrom(e.target.value);
              setPage(1);
            }}
          />
          <span className="text-gray-400">–</span>
          <input
            type="date"
            className="input"
            aria-label="To date"
            min={dateFrom || undefined}
            value={dateTo}
            onChange={(e) => {
              setDateTo(e.target.value);
              setPage(1);
            }}
          />
        </div>
        {dateFrom && dateTo && dateFrom > dateTo && (
          <p className="text-xs text-red-600 lg:col-span-3">The end date must be on or after the start date.</p>
        )}
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm">
          <thead className="bg-gray-50 text-xs font-medium text-gray-500">
            <tr>
              <th className="px-4 py-3">Employee</th>
              <th className="px-4 py-3">Date</th>
              <PunchHead label="Time in" />
              <PunchHead label="Time out" sub="(Break)" />
              <PunchHead label="Time in" sub="(Break)" />
              <PunchHead label="Time out" />
              <th className="px-4 py-3">Late</th>
              <th className="px-4 py-3">Undertime</th>
              <th className="px-4 py-3">Status</th>
              {canEdit && <th className="px-4 py-3 text-right">Action</th>}
            </tr>
          </thead>
          <tbody>
            {loading ? (
              <tr><td colSpan={canEdit ? 10 : 9} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
            ) : data?.data.length ? (
              data.data.map((log) => {
                const info = log.employee_information;
                return (
                  <tr key={log.id} className="border-t border-gray-100 align-top transition hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-semibold text-red-700">
                          {initials(info?.user)}
                        </div>
                        <div className="min-w-0">
                          <p className="truncate font-medium">{fullName(info?.user)}</p>
                          <p className="truncate text-xs text-gray-500">
                            {info?.employment_id ?? '—'} · {info?.department?.department_name ?? '—'}
                          </p>
                        </div>
                      </div>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(log.date)}</td>
                    <PunchCell time={log.time_in} method={log.time_in_method} />
                    <PunchCell time={log.time_out_am} method={log.time_out_am_method} />
                    <PunchCell time={log.time_in_pm} method={log.time_in_pm_method} />
                    <PunchCell time={log.time_out} method={log.time_out_method} />
                    <td className="px-4 py-3 text-gray-600">{formatMinutes(log.late_minutes)}</td>
                    <td className="px-4 py-3 text-gray-600">{formatMinutes(log.undertime_minutes)}</td>
                    <td className="px-4 py-3">
                      <AttendanceStatusBadge status={log.attendance_status} />
                      {log.is_edited && (
                        <p className="mt-1 text-xs text-gray-500" title={log.edit_remark ?? undefined}>Edited by HR</p>
                      )}
                    </td>
                    {canEdit && (
                      <td className="whitespace-nowrap px-4 py-3 text-right">
                        <Button variant="secondary" onClick={() => setEditing(log)}>
                          <Pencil className="h-4 w-4" />
                          Edit
                        </Button>
                      </td>
                    )}
                  </tr>
                );
              })
            ) : (
              <tr><td colSpan={canEdit ? 10 : 9} className="px-4 py-12 text-center text-gray-400">No attendance logs found.</td></tr>
            )}
          </tbody>
        </table>
      </div>

      {data && data.last_page > 1 && (
        <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
          <span>Page {data.current_page} of {data.last_page}</span>
          <div className="flex gap-2">
            <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
              <ChevronLeft className="h-4 w-4" />
              Prev
            </Button>
            <Button variant="secondary" disabled={page >= data.last_page} onClick={() => setPage((p) => p + 1)}>
              Next
              <ChevronRight className="h-4 w-4" />
            </Button>
          </div>
        </div>
      )}

      {canEdit && <AttendanceEditModal log={editing} onClose={() => setEditing(null)} onSave={handleSave} />}
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Daily Time Record by date range                                     */
/* ------------------------------------------------------------------ */
function DtrView({ service }: { service: AttendanceViewService }) {
  const toast = useToast();

  const [employeeSearch, setEmployeeSearch] = useState('');
  const debouncedEmployeeSearch = useDebounce(employeeSearch);
  const [options, setOptions] = useState<AttendanceEmployeeOption[]>([]);
  const [employeeId, setEmployeeId] = useState('');

  const [rangeKey, setRangeKey] = useState<RangeKey>('month');
  const [month, setMonth] = useState(currentMonth());
  const [customFrom, setCustomFrom] = useState('');
  const [customTo, setCustomTo] = useState('');

  const [dtr, setDtr] = useState<Dtr | null>(null);
  const [loading, setLoading] = useState(false);

  const range = rangeFor(rangeKey, month, customFrom, customTo);

  useEffect(() => {
    service
      .employees(debouncedEmployeeSearch)
      .then((res) => setOptions(res.data))
      .catch(() => setOptions([]));
  }, [service, debouncedEmployeeSearch]);

  const load = useCallback(async () => {
    if (!employeeId || !range) {
      setDtr(null);
      return;
    }
    setLoading(true);
    try {
      const res = await service.dtr({
        employee_id: Number(employeeId),
        date_from: range.from,
        date_to: range.to,
      });
      setDtr(res.data);
    } catch (err) {
      setDtr(null);
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
    // range is rebuilt each render, so depend on its two ends
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [employeeId, range?.from, range?.to, service, toast]);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-1 gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input
            className="input pl-9"
            placeholder="Find employee"
            value={employeeSearch}
            onChange={(e) => setEmployeeSearch(e.target.value)}
          />
        </div>
        <select
          className="input"
          aria-label="Employee"
          value={employeeId}
          onChange={(e) => setEmployeeId(e.target.value)}
        >
          <option value="">Select employee</option>
          {options.map((o) => (
            <option key={o.id} value={o.id}>
              {o.employment_id} · {fullName(o.user)}
            </option>
          ))}
        </select>
        <select
          className="input"
          aria-label="Date range"
          value={rangeKey}
          onChange={(e) => setRangeKey(e.target.value as RangeKey)}
        >
          {rangeOptions.map((o) => (
            <option key={o.key} value={o.key}>{o.label}</option>
          ))}
        </select>
        {rangeKey === 'custom' ? (
          <div className="flex items-center gap-2">
            <input type="date" className="input" aria-label="From date" value={customFrom} onChange={(e) => setCustomFrom(e.target.value)} />
            <span className="text-gray-400">–</span>
            <input type="date" className="input" aria-label="To date" min={customFrom || undefined} value={customTo} onChange={(e) => setCustomTo(e.target.value)} />
          </div>
        ) : (
          <input type="month" className="input" aria-label="Month" value={month} onChange={(e) => e.target.value && setMonth(e.target.value)} />
        )}
        {rangeKey === 'custom' && customFrom && customTo && customFrom > customTo && (
          <p className="text-xs text-red-600 lg:col-span-4">The end date must be on or after the start date.</p>
        )}
      </div>

      {!employeeId || !range ? (
        <div className="rounded-2xl border border-dashed border-gray-300 bg-white py-16 text-center text-sm text-gray-500">
          Select an employee and a date range to see the Daily Time Record.
        </div>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
          {dtr && (
            <div className="border-b border-gray-100 p-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p className="font-semibold">{fullName(dtr.employee.user)}</p>
                  <p className="text-sm text-gray-500">
                    {dtr.employee.employment_id} · {dtr.employee.department?.department_name ?? '—'}
                    {dtr.employee.unit_section ? ` · ${dtr.employee.unit_section.unit_section_name}` : ''}
                    {dtr.employee.position ? ` · ${dtr.employee.position.position_title}` : ''}
                  </p>
                  <p className="mt-1 text-xs text-gray-500">
                    {formatDate(dtr.date_from)} – {formatDate(dtr.date_to)}
                  </p>
                </div>
                <DtrActions dtr={dtr} disabled={loading} />
              </div>

              <dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                  ['Days present', String(dtr.totals.days_present)],
                  ['Regular hours', formatMinutes(dtr.totals.regular_minutes)],
                  ['Overtime (approved)', formatMinutes(dtr.totals.overtime_minutes)],
                  ['Total hours', formatMinutes(dtr.totals.total_minutes)],
                  ['Late', `${dtr.totals.late_count}× · ${formatMinutes(dtr.totals.late_minutes)}`],
                  ['Undertime', `${dtr.totals.undertime_count}× · ${formatMinutes(dtr.totals.undertime_minutes)}`],
                  ['Leave days', String(dtr.totals.leave_days)],
                  ['Break (lunch)', formatMinutes(dtr.totals.break_minutes)],
                ].map(([label, value]) => (
                  <div key={label} className="rounded-xl bg-gray-50 px-3 py-2">
                    <dt className="text-xs text-gray-500">{label}</dt>
                    <dd className="text-sm font-semibold">{value}</dd>
                  </div>
                ))}
              </dl>
              <p className="mt-3 text-xs text-gray-500">
                Regular hours are the time inside the scheduled shift, without the lunch break (the real lunch when the
                employee scanned out and back in for lunch, otherwise the standard break). Time outside the shift
                {dtr.totals.beyond_shift_minutes > 0 ? ` (${formatMinutes(dtr.totals.beyond_shift_minutes)} in this period)` : ''} is
                not counted unless an overtime request was approved.
              </p>
            </div>
          )}

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-gray-50 text-xs font-medium text-gray-500">
                <tr>
                  <th className="px-4 py-3">Date</th>
                  <PunchHead label="Time in" />
                  <PunchHead label="Time out" sub="(Break)" />
                  <PunchHead label="Time in" sub="(Break)" />
                  <PunchHead label="Time out" />
                  <th className="px-4 py-3">Regular</th>
                  <th className="px-4 py-3">Overtime</th>
                  <th className="px-4 py-3">Late</th>
                  <th className="px-4 py-3">Undertime</th>
                  <th className="px-4 py-3">Status</th>
                </tr>
              </thead>
              <tbody>
                {loading ? (
                  <tr><td colSpan={10} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
                ) : dtr ? (
                  dtr.rows.map((row) => (
                    <tr
                      key={row.date}
                      className={`border-t border-gray-100 ${row.status ? '' : 'text-gray-400'}`}
                    >
                      <td className="whitespace-nowrap px-4 py-2.5">{row.day}, {formatDate(row.date)}</td>
                      <td className="whitespace-nowrap px-4 py-2.5">{formatTime(row.time_in)}</td>
                      <td className="whitespace-nowrap px-4 py-2.5">{formatTime(row.time_out_am)}</td>
                      <td className="whitespace-nowrap px-4 py-2.5">{formatTime(row.time_in_pm)}</td>
                      <td className="whitespace-nowrap px-4 py-2.5">{formatTime(row.time_out)}</td>
                      <td className="px-4 py-2.5">{formatMinutes(row.regular_minutes)}</td>
                      <td className="px-4 py-2.5">{formatMinutes(row.overtime_minutes)}</td>
                      <td className="px-4 py-2.5">{formatMinutes(row.late_minutes)}</td>
                      <td className="px-4 py-2.5">{formatMinutes(row.undertime_minutes)}</td>
                      <td className="px-4 py-2.5">
                        <AttendanceStatusBadge status={row.status} />
                        {row.is_edited && <span className="ml-2 text-xs text-gray-500" title={row.edit_remark ?? undefined}>Edited</span>}
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr><td colSpan={10} className="px-4 py-12 text-center text-gray-400">No data.</td></tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Approved overtime per period (for payroll)                          */
/* ------------------------------------------------------------------ */
function OvertimeSummaryView({ service }: { service: AttendanceViewService }) {
  const toast = useToast();

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [departmentId, setDepartmentId] = useState('');
  const [departments, setDepartments] = useState<Department[]>([]);

  const [rangeKey, setRangeKey] = useState<RangeKey>('month');
  const [month, setMonth] = useState(currentMonth());
  const [customFrom, setCustomFrom] = useState('');
  const [customTo, setCustomTo] = useState('');

  const [summary, setSummary] = useState<OvertimeSummary | null>(null);
  const [loading, setLoading] = useState(false);

  const range = rangeFor(rangeKey, month, customFrom, customTo);

  useEffect(() => {
    departmentService
      .list({ per_page: 100 })
      .then((res) => setDepartments(res.data.data))
      .catch(() => setDepartments([]));
  }, []);

  const load = useCallback(async () => {
    if (!range) {
      setSummary(null);
      return;
    }
    setLoading(true);
    try {
      const res = await service.overtimeSummary({
        date_from: range.from,
        date_to: range.to,
        department_id: departmentId || undefined,
        search: debouncedSearch || undefined,
      });
      setSummary(res.data);
    } catch (err) {
      setSummary(null);
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
    // range is rebuilt each render, so depend on its two ends
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [range?.from, range?.to, departmentId, debouncedSearch, service, toast]);

  useEffect(() => {
    load();
  }, [load]);

  function handleCsv() {
    if (!summary) return;
    try {
      downloadOvertimeSummaryCsv(summary);
    } catch (err) {
      toast.error(getErrorMessage(err));
    }
  }

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-1 gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input
            className="input pl-9"
            placeholder="Search name or employee ID"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <select
          className="input"
          aria-label="Department"
          value={departmentId}
          onChange={(e) => setDepartmentId(e.target.value)}
        >
          <option value="">All departments</option>
          {departments.map((d) => (
            <option key={d.id} value={d.id}>{d.department_name}</option>
          ))}
        </select>
        <select
          className="input"
          aria-label="Date range"
          value={rangeKey}
          onChange={(e) => setRangeKey(e.target.value as RangeKey)}
        >
          {rangeOptions.map((o) => (
            <option key={o.key} value={o.key}>{o.label}</option>
          ))}
        </select>
        {rangeKey === 'custom' ? (
          <div className="flex items-center gap-2">
            <input type="date" className="input" aria-label="From date" value={customFrom} onChange={(e) => setCustomFrom(e.target.value)} />
            <span className="text-gray-400">–</span>
            <input type="date" className="input" aria-label="To date" min={customFrom || undefined} value={customTo} onChange={(e) => setCustomTo(e.target.value)} />
          </div>
        ) : (
          <input type="month" className="input" aria-label="Month" value={month} onChange={(e) => e.target.value && setMonth(e.target.value)} />
        )}
        {rangeKey === 'custom' && customFrom && customTo && customFrom > customTo && (
          <p className="text-xs text-red-600 lg:col-span-4">The end date must be on or after the start date.</p>
        )}
      </div>

      {!range ? (
        <div className="rounded-2xl border border-dashed border-gray-300 bg-white py-16 text-center text-sm text-gray-500">
          Choose a date range to see the approved overtime of all employees.
        </div>
      ) : (
        <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
          <div className="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 p-4">
            <div>
              <p className="font-semibold">Approved overtime summary</p>
              <p className="text-xs text-gray-500">
                {formatDate(range.from)} – {formatDate(range.to)} · only approved requests are counted
              </p>
            </div>
            <Button variant="secondary" onClick={handleCsv} disabled={loading || !summary || summary.rows.length === 0}>
              <FileSpreadsheet className="h-4 w-4" />
              Download CSV
            </Button>
          </div>

          {summary && (
            <dl className="grid grid-cols-3 gap-3 border-b border-gray-100 p-4">
              {[
                ['Employees with overtime', String(summary.totals.employees)],
                ['Approved requests', String(summary.totals.requests)],
                ['Total overtime', `${summary.totals.approved_hours.toFixed(2)} hrs`],
              ].map(([label, value]) => (
                <div key={label} className="rounded-xl bg-gray-50 px-3 py-2">
                  <dt className="text-xs text-gray-500">{label}</dt>
                  <dd className="text-sm font-semibold">{value}</dd>
                </div>
              ))}
            </dl>
          )}

          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-gray-50 text-xs font-medium text-gray-500">
                <tr>
                  <th className="px-4 py-3">Employee</th>
                  <th className="px-4 py-3">Department</th>
                  <th className="px-4 py-3 text-right">Approved requests</th>
                  <th className="px-4 py-3 text-right">Overtime (hours)</th>
                  <th className="px-4 py-3 text-right">Overtime (h m)</th>
                </tr>
              </thead>
              <tbody>
                {loading ? (
                  <tr><td colSpan={5} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
                ) : summary && summary.rows.length > 0 ? (
                  summary.rows.map((row) => (
                    <tr key={row.employee_id} className="border-t border-gray-100 transition hover:bg-gray-50">
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-semibold text-red-700">
                            {initials(row.user)}
                          </div>
                          <div className="min-w-0">
                            <p className="truncate font-medium">{fullName(row.user)}</p>
                            <p className="truncate text-xs text-gray-500">{row.employment_id ?? '—'}</p>
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-gray-600">
                        {row.department_name ?? '—'}
                        {row.unit_section_name ? ` · ${row.unit_section_name}` : ''}
                      </td>
                      <td className="px-4 py-3 text-right text-gray-600">{row.requests_count}</td>
                      <td className="px-4 py-3 text-right font-semibold">{row.approved_hours.toFixed(2)}</td>
                      <td className="px-4 py-3 text-right text-gray-600">{formatMinutes(row.approved_minutes)}</td>
                    </tr>
                  ))
                ) : (
                  <tr><td colSpan={5} className="px-4 py-12 text-center text-gray-400">No approved overtime in this period.</td></tr>
                )}
              </tbody>
              {summary && summary.rows.length > 0 && !loading && (
                <tfoot className="border-t border-gray-200 bg-gray-50 text-sm font-semibold">
                  <tr>
                    <td className="px-4 py-3" colSpan={2}>Total</td>
                    <td className="px-4 py-3 text-right">{summary.totals.requests}</td>
                    <td className="px-4 py-3 text-right">{formatHours(summary.totals.approved_minutes)}</td>
                    <td className="px-4 py-3 text-right">{formatMinutes(summary.totals.approved_minutes)}</td>
                  </tr>
                </tfoot>
              )}
            </table>
          </div>
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ */
interface Props {
  service: AttendanceViewService;
  description: string;
}

// Attendance logs, the DTR by date range and the overtime summary.
// Shared by the admin panel (view only) and the HR panel (view and edit).
export default function AttendancePage({ service, description }: Props) {
  const [view, setView] = useState<View>('logs');

  return (
    <div className="overflow-x-clip">
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Attendance</h2>
        <p className="text-sm text-gray-500">{description}</p>
      </div>

      <div className="mb-4 inline-flex flex-wrap rounded-full bg-gray-100 p-1">
        {([
          ['logs', 'Attendance logs'],
          ['dtr', 'DTR by date range'],
          ['overtime', 'Overtime summary'],
        ] as [View, string][]).map(([key, label]) => (
          <button
            key={key}
            type="button"
            onClick={() => setView(key)}
            className={`rounded-full px-4 py-1.5 text-sm font-medium transition ${
              view === key ? 'bg-white text-red-600 shadow-sm' : 'text-gray-600 hover:text-gray-900'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      {view === 'logs' && <Logs service={service} />}
      {view === 'dtr' && <DtrView service={service} />}
      {view === 'overtime' && <OvertimeSummaryView service={service} />}
    </div>
  );
}