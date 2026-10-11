import { ChevronLeft, ChevronRight, Plus, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import OvertimeRequestModal from '../../components/overtime/OvertimeRequestModal';
import OvertimeStatusBadge from '../../components/overtime/OvertimeStatusBadge';
import { useToast } from '../../hooks/useToast';
import { formatTime } from '../../lib/attendance';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatHours } from '../../lib/overtime';
import { overtimeRequestService } from '../../services/overtimeRequestService';
import type { PaginatedResponse } from '../../types/api';
import type { OvertimeRequest, OvertimeStatus } from '../../types/overtime';

type Tab = '' | OvertimeStatus;

const tabs: { key: Tab; label: string }[] = [
  { key: '', label: 'All' },
  { key: 'pending', label: 'Pending' },
  { key: 'approved', label: 'Approved' },
  { key: 'disapproved', label: 'Disapproved' },
  { key: 'cancelled', label: 'Cancelled' },
];

/**
 * Employee portal > Overtime > My Overtime
 * Role-Permission Matrix (Employee): Manage Overtime - View, Request and Cancel (own).
 * - Only a pending request can be cancelled. Once HR approved it, HR voids it.
 * - HR reviews an Employee's requests. The requester never reviews their own.
 */
export default function EmployeeMyOvertime() {
  const toast = useToast();

  const [data, setData] = useState<PaginatedResponse<OvertimeRequest> | null>(null);
  const [tab, setTab] = useState<Tab>('');
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);

  const [formOpen, setFormOpen] = useState(false);
  const [cancelling, setCancelling] = useState<OvertimeRequest | null>(null);
  const [cancelReason, setCancelReason] = useState('');
  const [cancelLoading, setCancelLoading] = useState(false);
  const [cancelError, setCancelError] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await overtimeRequestService.list({ page, overtime_status: tab || undefined });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, tab, toast]);

  useEffect(() => {
    load();
  }, [load]);

  function handleSubmitted(message: string) {
    toast.success(message);
    setFormOpen(false);
    setTab('');
    setPage(1);
    load();
  }

  async function handleCancel() {
    if (!cancelling) return;
    setCancelLoading(true);
    setCancelError('');
    try {
      const res = await overtimeRequestService.cancel(cancelling.id, cancelReason.trim());
      toast.success(res.message);
      setCancelling(null);
      load();
    } catch (err) {
      setCancelError(getErrorMessage(err));
    } finally {
      setCancelLoading(false);
    }
  }

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">My Overtime</h2>
          <p className="text-sm text-gray-500">
            {data ? `${data.total} total` : 'Loading...'} · HR reviews your requests. Once approved, only HR can void it.
          </p>
        </div>
        <Button onClick={() => setFormOpen(true)}>
          <Plus className="h-4 w-4" />
          Request overtime
        </Button>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap gap-2 border-b border-gray-100 p-4">
          {tabs.map((t) => (
            <button
              key={t.key}
              type="button"
              onClick={() => {
                setTab(t.key);
                setPage(1);
              }}
              className={`rounded-full px-3 py-1.5 text-sm font-medium transition ${
                tab === t.key ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
              }`}
            >
              {t.label}
            </button>
          ))}
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Overtime date</th>
                <th className="px-4 py-3">Time</th>
                <th className="px-4 py-3">Hours</th>
                <th className="px-4 py-3">Reason</th>
                <th className="px-4 py-3">Status</th>
                <th className="w-16 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={6} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((row) => (
                  <tr key={row.id} className="border-t border-gray-100 align-top transition hover:bg-gray-50">
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(row.overtime_date)}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                      {formatTime(row.start_time)} – {formatTime(row.end_time)}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatHours(row.total_hours)}</td>
                    <td className="max-w-xs px-4 py-3 text-gray-600">
                      <p className="line-clamp-2">{row.reason ?? '—'}</p>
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
                    <td className="px-4 py-3 text-right">
                      {row.overtime_status === 'pending' && (
                        <button
                          type="button"
                          title="Cancel request"
                          aria-label="Cancel request"
                          onClick={() => {
                            setCancelling(row);
                            setCancelReason('');
                            setCancelError('');
                          }}
                          className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                        >
                          <X className="h-4 w-4" />
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={6} className="px-4 py-12 text-center text-gray-400">
                    {tab ? 'No requests with this status.' : "You haven't requested any overtime yet."}
                  </td>
                </tr>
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

      <Modal open={cancelling !== null} title="Cancel overtime request" onClose={() => setCancelling(null)}>
        <p className="text-sm text-gray-600">
          Cancel your overtime request on{' '}
          <span className="font-semibold text-gray-900">{cancelling ? formatDate(cancelling.overtime_date) : ''}</span>?
        </p>
        <label className="mt-4 block text-sm font-medium text-gray-700" htmlFor="my-overtime-cancel-reason">
          Reason (optional)
        </label>
        <textarea
          id="my-overtime-cancel-reason"
          className="input mt-1"
          rows={3}
          maxLength={255}
          value={cancelReason}
          onChange={(e) => setCancelReason(e.target.value)}
        />
        {cancelError && <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{cancelError}</p>}
        <div className="mt-6 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setCancelling(null)}>Keep request</Button>
          <Button onClick={handleCancel} loading={cancelLoading}>Cancel request</Button>
        </div>
      </Modal>
    </div>
  );
}