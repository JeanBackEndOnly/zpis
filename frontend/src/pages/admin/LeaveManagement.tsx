import { ChevronLeft, ChevronRight, Eye, Plus, Search, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../components/Button/Button';
import LeaveDetailModal from '../../components/admin/leave/LeaveDetailModal';
import LeaveStatusBadge from '../../components/leave/LeaveStatusBadge';
import Modal from '../../components/Modal/Modal';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import {
  fullName,
  initials,
  leaveTypeLabels,
  leaveTypeText,
  summarizeDates,
} from '../../lib/leave';
import { departmentService } from '../../services/admin/departmentService';
import { leaveRequestService } from '../../services/leaveRequestService';
import { leaveDetailService } from '../../services/admin/leaveDetailService';
import type { Department } from '../../types/admin/organization';
import type { PaginatedResponse } from '../../types/api';
import type { LeaveCounts, LeaveRequest, LeaveStatus, LeaveType } from '../../types/leave';

type Tab = '' | LeaveStatus;

const typeOptions = (Object.keys(leaveTypeLabels) as LeaveType[]).map((value) => ({
  value,
  label: leaveTypeLabels[value],
}));

const emptyCounts: LeaveCounts = {
  pending: 0,
  approve: 0,
  disapproved: 0,
  cancellation_requested: 0,
  cancelled: 0,
};

export default function LeaveManagement() {
  const toast = useToast();

  const [tab, setTab] = useState<Tab>('pending');
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [leaveType, setLeaveType] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  const [departments, setDepartments] = useState<Department[]>([]);
  const [data, setData] = useState<PaginatedResponse<LeaveRequest> | null>(null);
  const [counts, setCounts] = useState<LeaveCounts>(emptyCounts);
  const [loading, setLoading] = useState(true);

  const [viewing, setViewing] = useState<LeaveRequest | null>(null);
  // Cancelling the admin's OWN request (pending: cancelled now, approved: HR must confirm)
  const [cancelling, setCancelling] = useState<LeaveRequest | null>(null);
  const [cancelReason, setCancelReason] = useState('');
  const [cancelLoading, setCancelLoading] = useState(false);
  const [cancelError, setCancelError] = useState('');

  // Only filter by dates when both are set and in the right order
  const dateReady = !!dateFrom && !!dateTo && dateFrom <= dateTo;

  const filters = useMemo(
    () => ({
      leave_status: tab || undefined,
      leave_type: leaveType || undefined,
      department_id: departmentId || undefined,
      search: debouncedSearch || undefined,
      date_from: dateReady ? dateFrom : undefined,
      date_to: dateReady ? dateTo : undefined,
    }),
    [tab, leaveType, departmentId, debouncedSearch, dateReady, dateFrom, dateTo],
  );

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await leaveDetailService.list({ page, ...filters });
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

  function openCancel(leave: LeaveRequest) {
    setCancelling(leave);
    setCancelReason('');
    setCancelError('');
  }

  async function runCancel() {
    if (!cancelling) return;

    setCancelLoading(true);
    setCancelError('');
    try {
      const res = await leaveRequestService.cancel(cancelling.id, cancelReason.trim());
      toast.success(res.message);
      setCancelling(null);
      setViewing(null);
      load();
    } catch (err) {
      setCancelError(getErrorMessage(err));
    } finally {
      setCancelLoading(false);
    }
  }

  const tabs: { key: Tab; label: string; count: number }[] = [
    { key: 'pending', label: 'Pending', count: counts.pending },
    { key: 'approve', label: 'Approved', count: counts.approve },
    { key: 'disapproved', label: 'Disapproved', count: counts.disapproved },
    { key: 'cancellation_requested', label: 'Cancellation requests', count: counts.cancellation_requested },
    { key: 'cancelled', label: 'Cancelled', count: counts.cancelled },
    { key: '', label: 'All', count: Object.values(counts).reduce((sum, n) => sum + n, 0) },
  ];

  const cancellingApproved = cancelling?.leave_status === 'approve';

  return (
    <div className="overflow-x-clip">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Leave Management</h2>
          <p className="text-sm text-gray-500">
            View every employee's leave requests. Approvals are done by HR; you can request and cancel your own leave.
          </p>
        </div>
        <Link
          to="/leave"
          className="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700"
        >
          <Plus className="h-4 w-4" />
          My leave / Request a leave
        </Link>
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
        <div className="grid grid-cols-1 gap-3 border-b border-gray-100 p-4 sm:grid-cols-2 lg:grid-cols-4">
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
            aria-label="Leave type"
            value={leaveType}
            onChange={(e) => {
              setLeaveType(e.target.value);
              setPage(1);
            }}
          >
            <option value="">All leave types</option>
            {typeOptions.map((o) => (
              <option key={o.value} value={o.value}>{o.label}</option>
            ))}
          </select>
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
              aria-label="Leave dates from"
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
              aria-label="Leave dates to"
              min={dateFrom || undefined}
              value={dateTo}
              onChange={(e) => {
                setDateTo(e.target.value);
                setPage(1);
              }}
            />
          </div>
          {dateFrom && dateTo && dateFrom > dateTo && (
            <p className="text-xs text-red-600 lg:col-span-4">The end date must be on or after the start date.</p>
          )}
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Employee</th>
                <th className="px-4 py-3">Leave</th>
                <th className="px-4 py-3">Date(s)</th>
                <th className="px-4 py-3">Days</th>
                <th className="px-4 py-3">Requested</th>
                <th className="px-4 py-3">Status</th>
                <th className="w-24 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((leave) => {
                  const info = leave.employee_information;
                  return (
                    <tr key={leave.id} className="border-t border-gray-100 align-top transition hover:bg-gray-50">
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-semibold text-red-700">
                            {initials(info?.user)}
                          </div>
                          <div className="min-w-0">
                            <p className="truncate font-medium">
                              {fullName(info?.user)}
                              {leave.is_own && <span className="ml-2 rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-600">You</span>}
                            </p>
                            <p className="truncate text-xs text-gray-500">
                              {info?.employment_id ?? '—'} · {info?.department?.department_name ?? '—'}
                            </p>
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3">
                        <p className="font-medium">{leaveTypeText(leave)}</p>
                        <p className="max-w-[16rem] truncate text-xs text-gray-500">{leave.purpose}</p>
                      </td>
                      <td className="px-4 py-3 text-gray-600">
                        {summarizeDates(leave.leave_dates.map((d) => d.leave_date))}
                      </td>
                      <td className="px-4 py-3 text-gray-600">{leave.number_of_days}</td>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(leave.request_date)}</td>
                      <td className="px-4 py-3">
                        <LeaveStatusBadge status={leave.leave_status} />
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex justify-end gap-1">
                          <button
                            type="button"
                            title="View details"
                            aria-label="View details"
                            onClick={() => setViewing(leave)}
                            className="rounded-lg p-2 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                          >
                            <Eye className="h-4 w-4" />
                          </button>
                          {leave.is_own && (leave.leave_status === 'pending' || leave.leave_status === 'approve') && (
                            <button
                              type="button"
                              title={leave.leave_status === 'approve' ? 'Request cancellation' : 'Cancel my request'}
                              aria-label={leave.leave_status === 'approve' ? 'Request cancellation' : 'Cancel my request'}
                              onClick={() => openCancel(leave)}
                              className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                            >
                              <X className="h-4 w-4" />
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })
              ) : (
                <tr><td colSpan={7} className="px-4 py-12 text-center text-gray-400">No leave requests found.</td></tr>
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

      <LeaveDetailModal leave={viewing} onClose={() => setViewing(null)} onCancel={openCancel} />

      <Modal
        open={cancelling !== null}
        title={cancellingApproved ? 'Request leave cancellation' : 'Cancel leave request'}
        onClose={() => setCancelling(null)}
      >
        <p className="text-sm text-gray-600">
          {cancellingApproved ? 'Ask HR to cancel your approved' : 'Cancel your'}{' '}
          <span className="font-semibold text-gray-900">{cancelling ? leaveTypeText(cancelling) : ''}</span> request for{' '}
          <span className="font-semibold text-gray-900">
            {cancelling ? summarizeDates(cancelling.leave_dates.map((d) => d.leave_date)) : ''}
          </span>
          ?
        </p>
        {cancellingApproved && (
          <>
            <p className="mt-2 text-sm text-gray-500">
              The leave stays approved until HR confirms the cancellation. Your leave credits are returned then.
            </p>
            <label className="mt-4 block text-sm font-medium text-gray-700" htmlFor="admin-cancel-reason">
              Reason
            </label>
            <textarea
              id="admin-cancel-reason"
              className="input mt-1"
              rows={3}
              maxLength={255}
              value={cancelReason}
              onChange={(e) => setCancelReason(e.target.value)}
            />
          </>
        )}
        {cancelError && <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{cancelError}</p>}
        <div className="mt-6 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setCancelling(null)}>Keep request</Button>
          <Button
            onClick={runCancel}
            loading={cancelLoading}
            disabled={cancellingApproved && cancelReason.trim() === ''}
          >
            {cancellingApproved ? 'Send request' : 'Cancel request'}
          </Button>
        </div>
      </Modal>
    </div>
  );
}