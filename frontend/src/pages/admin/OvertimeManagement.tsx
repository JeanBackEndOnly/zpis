import { Ban, Check, ChevronLeft, ChevronRight, Plus, Search, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import OvertimeRequestModal from '../../components/overtime/OvertimeRequestModal';
import OvertimeStatusBadge from '../../components/overtime/OvertimeStatusBadge';
import { useAuth } from '../../features/auth/useAuth';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { formatTime } from '../../lib/attendance';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { fullName, initials } from '../../lib/leave';
import { formatHours } from '../../lib/overtime';
import { departmentService } from '../../services/admin/departmentService';
import { overtimeDetailService } from '../../services/admin/overtimeDetailService';
import { overtimeRequestService } from '../../services/overtimeRequestService';
import type { Department } from '../../types/admin/organization';
import type { PaginatedResponse } from '../../types/api';
import type { OvertimeCounts, OvertimeRequest, OvertimeStatus } from '../../types/overtime';

type Tab = '' | OvertimeStatus;
type ActionType = 'approve' | 'disapprove' | 'void' | 'cancel';

const emptyCounts: OvertimeCounts = { pending: 0, approved: 0, disapproved: 0, cancelled: 0 };

const actionText: Record<ActionType, { title: string; button: string; remarkRequired: boolean }> = {
  approve: { title: 'Approve Overtime', button: 'Approve', remarkRequired: false },
  disapprove: { title: 'Disapprove Overtime', button: 'Disapprove', remarkRequired: true },
  void: { title: 'Void Overtime', button: 'Void', remarkRequired: true },
  cancel: { title: 'Cancel Overtime Request', button: 'Cancel request', remarkRequired: false },
};

const iconButton = 'rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600';

export default function OvertimeManagement() {
  const toast = useToast();
  const { user } = useAuth();
  const isHr = user?.user_role === 'hr';

  const [tab, setTab] = useState<Tab>('pending');
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [departmentId, setDepartmentId] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  const [departments, setDepartments] = useState<Department[]>([]);
  const [data, setData] = useState<PaginatedResponse<OvertimeRequest> | null>(null);
  const [counts, setCounts] = useState<OvertimeCounts>(emptyCounts);
  const [loading, setLoading] = useState(true);

  const [formOpen, setFormOpen] = useState(false);

  // Approve / disapprove / void (HR) and cancel (own pending request)
  const [action, setAction] = useState<{ type: ActionType; row: OvertimeRequest } | null>(null);
  const [remark, setRemark] = useState('');
  const [actionLoading, setActionLoading] = useState(false);
  const [actionError, setActionError] = useState('');

  // Only filter by dates when both are set and in the right order
  const dateReady = !!dateFrom && !!dateTo && dateFrom <= dateTo;

  const filters = useMemo(
    () => ({
      overtime_status: tab || undefined,
      department_id: departmentId || undefined,
      search: debouncedSearch || undefined,
      date_from: dateReady ? dateFrom : undefined,
      date_to: dateReady ? dateTo : undefined,
    }),
    [tab, departmentId, debouncedSearch, dateReady, dateFrom, dateTo],
  );

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await overtimeDetailService.list({ page, ...filters });
      setData(res.data);
      setCounts(res.counts);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, filters, toast]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    departmentService
      .list({ per_page: 100 })
      .then((res) => setDepartments(res.data.data))
      .catch(() => setDepartments([]));
  }, []);

  function openAction(type: ActionType, row: OvertimeRequest) {
    setAction({ type, row });
    setRemark('');
    setActionError('');
  }

  async function runAction() {
    if (!action) return;
    const { type, row } = action;
    const text = remark.trim();

    setActionLoading(true);
    setActionError('');
    try {
      const res =
        type === 'approve'
          ? await overtimeDetailService.approve(row.id)
          : type === 'disapprove'
            ? await overtimeDetailService.disapprove(row.id, text)
            : type === 'void'
              ? await overtimeDetailService.void(row.id, text)
              : await overtimeRequestService.cancel(row.id, text);

      toast.success(res.message);
      setAction(null);
      load();
    } catch (err) {
      setActionError(getErrorMessage(err));
    } finally {
      setActionLoading(false);
    }
  }

  function handleSubmitted(message: string) {
    toast.success(message);
    setFormOpen(false);
    setTab('pending');
    setPage(1);
    load();
  }

  const tabs: { key: Tab; label: string; count: number }[] = [
    { key: 'pending', label: 'Pending', count: counts.pending },
    { key: 'approved', label: 'Approved', count: counts.approved },
    { key: 'disapproved', label: 'Disapproved', count: counts.disapproved },
    { key: 'cancelled', label: 'Cancelled', count: counts.cancelled },
    { key: '', label: 'All', count: Object.values(counts).reduce((sum, n) => sum + n, 0) },
  ];

  const info = action ? actionText[action.type] : null;
  const actionOwner = action ? fullName(action.row.employee_information?.user) : '';

  return (
    <div className="overflow-x-clip">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Overtime</h2>
          <p className="text-sm text-gray-500">
            {isHr
              ? "Review employees' overtime requests. You cannot review your own request."
              : "View every employee's overtime requests. Approvals are done by HR; you can request and cancel your own overtime."}
          </p>
        </div>
        <Button onClick={() => setFormOpen(true)}>
          <Plus className="h-4 w-4" />
          Request overtime
        </Button>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        {/* Status tabs */}
        <div className="flex flex-wrap gap-2 border-b border-gray-100 p-4">
          {tabs.map((t) => (
            <button
              key={t.key}
              type="button"
              onClick={() => {
                setTab(t.key);
                setPage(1);
              }}
              className={`flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium transition ${
                tab === t.key ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
              }`}
            >
              {t.label}
              <span
                className={`rounded-full px-1.5 text-xs ${
                  tab === t.key ? 'bg-white/20 text-white' : 'bg-white text-gray-500'
                }`}
              >
                {t.count}
              </span>
            </button>
          ))}
        </div>

        {/* Filters */}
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
              aria-label="Overtime date from"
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
              aria-label="Overtime date to"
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
                <th className="px-4 py-3">Overtime date</th>
                <th className="px-4 py-3">Time</th>
                <th className="px-4 py-3">Hours</th>
                <th className="px-4 py-3">Reason</th>
                <th className="px-4 py-3">Status</th>
                <th className="w-32 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((row) => {
                  const emp = row.employee_information;
                  // HR reviews other people's requests only
                  const canReview = isHr && !row.is_own;
                  return (
                    <tr key={row.id} className="border-t border-gray-100 align-top transition hover:bg-gray-50">
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-semibold text-red-700">
                            {initials(emp?.user)}
                          </div>
                          <div className="min-w-0">
                            <p className="truncate font-medium">
                              {fullName(emp?.user)}
                              {row.is_own && <span className="ml-2 rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-600">You</span>}
                            </p>
                            <p className="truncate text-xs text-gray-500">
                              {emp?.employment_id ?? '—'} · {emp?.department?.department_name ?? '—'}
                            </p>
                          </div>
                        </div>
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(row.overtime_date)}</td>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                        {formatTime(row.start_time)} – {formatTime(row.end_time)}
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatHours(row.total_hours)}</td>
                      <td className="max-w-[16rem] px-4 py-3 text-gray-600">
                        <p className="line-clamp-2" title={row.reason ?? undefined}>{row.reason ?? '—'}</p>
                      </td>
                      <td className="px-4 py-3">
                        <OvertimeStatusBadge status={row.overtime_status} />
                        {row.overtime_status === 'disapproved' && row.review_remark && (
                          <p className="mt-1 max-w-[12rem] text-xs text-gray-500">{row.review_remark}</p>
                        )}
                        {row.overtime_status === 'cancelled' && row.cancel_reason && (
                          <p className="mt-1 max-w-[12rem] text-xs text-gray-500">{row.cancel_reason}</p>
                        )}
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex justify-end gap-1">
                          {canReview && row.overtime_status === 'pending' && (
                            <>
                              <button type="button" title="Approve" aria-label="Approve" onClick={() => openAction('approve', row)} className={iconButton}>
                                <Check className="h-4 w-4" />
                              </button>
                              <button type="button" title="Disapprove" aria-label="Disapprove" onClick={() => openAction('disapprove', row)} className={iconButton}>
                                <X className="h-4 w-4" />
                              </button>
                            </>
                          )}
                          {canReview && row.overtime_status === 'approved' && (
                            <button type="button" title="Void" aria-label="Void" onClick={() => openAction('void', row)} className={iconButton}>
                              <Ban className="h-4 w-4" />
                            </button>
                          )}
                          {row.is_own && row.overtime_status === 'pending' && (
                            <button type="button" title="Cancel my request" aria-label="Cancel my request" onClick={() => openAction('cancel', row)} className={iconButton}>
                              <X className="h-4 w-4" />
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })
              ) : (
                <tr><td colSpan={7} className="px-4 py-12 text-center text-gray-400">No overtime requests found.</td></tr>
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
      </div>

      <OvertimeRequestModal open={formOpen} onClose={() => setFormOpen(false)} onSubmitted={handleSubmitted} />

      {/* Approve / disapprove / void / cancel */}
      <Modal open={action !== null} title={info?.title ?? ''} onClose={() => setAction(null)}>
        {action && info && (
          <>
            <p className="text-sm text-gray-600">
              {action.type === 'cancel' ? 'Cancel your' : `${info.button}`}{' '}
              {action.type === 'cancel' ? '' : <span className="font-semibold text-gray-900">{actionOwner}</span>}
              {action.type === 'cancel' ? '' : "'s"} overtime request on{' '}
              <span className="font-semibold text-gray-900">{formatDate(action.row.overtime_date)}</span> (
              {formatTime(action.row.start_time)} – {formatTime(action.row.end_time)},{' '}
              {formatHours(action.row.total_hours)})?
            </p>

            {(info.remarkRequired || action.type === 'cancel') && (
              <>
                <label className="mt-4 block text-sm font-medium text-gray-700" htmlFor="overtime-remark">
                  {action.type === 'cancel' ? 'Reason (optional)' : 'Remark'}
                </label>
                <textarea
                  id="overtime-remark"
                  className="input mt-1"
                  rows={3}
                  maxLength={255}
                  value={remark}
                  onChange={(e) => setRemark(e.target.value)}
                />
              </>
            )}

            {actionError && <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{actionError}</p>}

            <div className="mt-6 flex justify-end gap-2">
              <Button variant="secondary" onClick={() => setAction(null)}>
                {action.type === 'cancel' ? 'Keep request' : 'Close'}
              </Button>
              <Button
                onClick={runAction}
                loading={actionLoading}
                disabled={info.remarkRequired && remark.trim() === ''}
              >
                {info.button}
              </Button>
            </div>
          </>
        )}
      </Modal>
    </div>
  );
}