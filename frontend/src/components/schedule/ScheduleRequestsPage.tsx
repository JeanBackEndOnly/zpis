import { Check, ChevronLeft, ChevronRight, Eye, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Button from '../Button/Button';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { fullName } from '../../lib/leave';
import type { ScheduleBatchService } from '../../services/admin/scheduleBatchService';
import type { ScheduleBatch, ScheduleBatchStatus } from '../../types/admin/scheduleBatch';
import type { PaginatedResponse } from '../../types/api';

const statusStyles: Record<ScheduleBatchStatus, string> = {
  draft: 'bg-gray-100 text-gray-600 ring-gray-500/20',
  submitted: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  approved: 'bg-green-50 text-green-700 ring-green-600/20',
  rejected: 'bg-red-50 text-red-700 ring-red-600/20',
};

const statusLabels: Record<ScheduleBatchStatus, string> = {
  draft: 'Draft',
  submitted: 'Submitted',
  approved: 'Approved',
  rejected: 'Rejected',
};

type Variant = 'admin' | 'hr';

// Wording that differs between the admin override screen and the HR review screen
const copy: Record<
  Variant,
  { title: string; description: string; reviewNote: string; cannotReview: string }
> = {
  admin: {
    title: 'Schedule Approvals',
    description:
      "Heads submit schedules and HR approves them. As admin you approve HR's own schedule (override).",
    reviewNote:
      "You are reviewing this as the admin override for HR's own schedule. Your decision is recorded in the audit log.",
    cannotReview:
      "You cannot review this request. HR reviews requests from heads, and nobody reviews their own request. The admin override only covers HR's own schedule.",
  },
  hr: {
    title: 'Schedule Requests',
    description:
      'Heads submit the schedule of their department or unit for your review. Only Approved schedules are official.',
    reviewNote: 'Your decision is recorded in the audit log and the requester can see your remark.',
    cannotReview:
      "You cannot review this request. Nobody reviews their own request, and HR's own schedule is approved by an admin (override).",
  },
};

const roleLabel = (role?: string) => (!role ? '' : role === 'hr' ? 'HR' : role.charAt(0).toUpperCase() + role.slice(1));

// "08:00:00" -> "8:00 AM"
function formatTime(value: string) {
  const [h, m] = value.split(':').map(Number);
  if (Number.isNaN(h) || Number.isNaN(m)) return value;
  return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h >= 12 ? 'PM' : 'AM'}`;
}

function StatusPill({ status }: { status: ScheduleBatchStatus }) {
  return (
    <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusStyles[status]}`}>
      {statusLabels[status]}
    </span>
  );
}

const target = (batch: ScheduleBatch) =>
  [batch.department?.department_name, batch.unit_section?.unit_section_name].filter(Boolean).join(' · ') || '—';

/* ------------------------------------------------------------------ */
/* Review modal                                                        */
/* ------------------------------------------------------------------ */

function ReviewModal({
  service,
  variant,
  batchId,
  onClose,
  onChanged,
}: {
  service: ScheduleBatchService;
  variant: Variant;
  batchId: number;
  onClose: () => void;
  onChanged: () => void;
}) {
  const toast = useToast();
  const [batch, setBatch] = useState<ScheduleBatch | null>(null);
  const [loadError, setLoadError] = useState('');
  const [remark, setRemark] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState<'approve' | 'reject' | null>(null);

  useEffect(() => {
    let cancelled = false;
    service
      .get(batchId)
      .then((res) => !cancelled && setBatch(res.data))
      .catch((err) => !cancelled && setLoadError(getErrorMessage(err)));
    return () => {
      cancelled = true;
    };
  }, [service, batchId]);

  async function decide(kind: 'approve' | 'reject') {
    if (!batch) return;

    if (kind === 'reject' && remark.trim().length < 3) {
      setError('Please enter a remark so the requester knows what to fix.');
      return;
    }

    setError('');
    setBusy(kind);
    try {
      const res =
        kind === 'approve'
          ? await service.approve(batch.id, remark.trim())
          : await service.reject(batch.id, remark.trim());
      toast.success(res.message);
      onChanged();
      onClose();
    } catch (err) {
      const validation = getValidationErrors(err);
      setError(validation.remark?.[0] ?? getErrorMessage(err));
      setBusy(null);
    }
  }

  if (loadError) return <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{loadError}</p>;
  if (!batch) return <p className="py-10 text-center text-gray-400">Loading...</p>;

  const schedules = batch.employee_schedules ?? [];

  return (
    <div>
      <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
        <div>
          <dt className="text-xs text-gray-500">Department / unit</dt>
          <dd className="mt-0.5 font-medium text-gray-900">{target(batch)}</dd>
        </div>
        <div>
          <dt className="text-xs text-gray-500">Period</dt>
          <dd className="mt-0.5 font-medium text-gray-900">
            {formatDate(batch.period_start)} – {formatDate(batch.period_end)}
          </dd>
        </div>
        <div>
          <dt className="text-xs text-gray-500">Requested by</dt>
          <dd className="mt-0.5 font-medium text-gray-900">
            {batch.creator?.full_name ?? '—'} <span className="text-gray-500">({roleLabel(batch.creator?.user_role)})</span>
          </dd>
        </div>
        <div>
          <dt className="text-xs text-gray-500">Status</dt>
          <dd className="mt-0.5"><StatusPill status={batch.status} /></dd>
        </div>
        {batch.reviewed_at && (
          <div className="sm:col-span-2">
            <dt className="text-xs text-gray-500">Reviewed</dt>
            <dd className="mt-0.5 text-gray-900">
              {formatDate(batch.reviewed_at)} by {batch.reviewer?.full_name ?? '—'}
              {batch.review_remark ? ` · Remark: ${batch.review_remark}` : ''}
            </dd>
          </div>
        )}
      </dl>

      <div className="mt-5 overflow-hidden rounded-xl border border-gray-200">
        <div className="max-h-64 overflow-auto">
          <table className="w-full text-left text-sm">
            <thead className="sticky top-0 bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-3 py-2">Employee</th>
                <th className="px-3 py-2">Schedule</th>
                <th className="px-3 py-2">Date</th>
              </tr>
            </thead>
            <tbody>
              {schedules.length ? (
                schedules.map((row) => (
                  <tr key={row.id} className="border-t border-gray-100">
                    <td className="px-3 py-2">
                      <p className="font-medium text-gray-900">{fullName(row.employee_information?.user)}</p>
                      <p className="text-xs text-gray-500">{row.employee_information?.employment_id}</p>
                    </td>
                    <td className="px-3 py-2 text-gray-600">
                      {row.schedule_template
                        ? `${row.schedule_template.schedule_name} · ${formatTime(row.schedule_template.schedule_from)} – ${formatTime(row.schedule_template.schedule_to)}`
                        : '—'}
                    </td>
                    <td className="whitespace-nowrap px-3 py-2 text-gray-600">{formatDate(row.schedule_date ?? row.effective_date)}</td>
                  </tr>
                ))
              ) : (
                <tr><td colSpan={3} className="px-3 py-8 text-center text-gray-400">No employee schedules in this request yet.</td></tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {batch.can_review ? (
        <div className="mt-5">
          <label className="block">
            <span className="mb-1.5 block text-sm font-medium text-gray-700">Remark (required to reject)</span>
            <textarea
              className="input min-h-20"
              maxLength={255}
              value={remark}
              onChange={(e) => setRemark(e.target.value)}
              placeholder="Add a remark for the requester"
            />
          </label>
          {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
          <p className="mt-2 text-xs text-gray-400">{copy[variant].reviewNote}</p>
          <div className="mt-4 flex flex-wrap justify-end gap-2">
            <Button variant="secondary" onClick={onClose}>Close</Button>
            <Button variant="danger" loading={busy === 'reject'} disabled={busy !== null} onClick={() => decide('reject')}>
              <X className="h-4 w-4" />
              Reject
            </Button>
            <Button variant="success" loading={busy === 'approve'} disabled={busy !== null} onClick={() => decide('approve')}>
              <Check className="h-4 w-4" />
              Approve
            </Button>
          </div>
        </div>
      ) : (
        <div className="mt-5">
          <p className="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-500">
            {batch.status === 'submitted'
              ? copy[variant].cannotReview
              : 'Only submitted requests can be reviewed. Only Approved schedules are official.'}
          </p>
          <div className="mt-4 flex justify-end">
            <Button variant="secondary" onClick={onClose}>Close</Button>
          </div>
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

interface Props {
  service: ScheduleBatchService; // admin or HR schedule-batches API
  variant: Variant;
}

/**
 * Schedule requests (batches) submitted by heads or HR.
 *  - HR reviews requests from heads (never its own).
 *  - Admin only steps in as the override for HR's own schedule.
 */
export default function ScheduleRequestsPage({ service, variant }: Props) {
  const toast = useToast();
  const text = copy[variant];

  const [data, setData] = useState<PaginatedResponse<ScheduleBatch> | null>(null);
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const [needsMe, setNeedsMe] = useState(false);
  const [loading, setLoading] = useState(true);
  const [reviewingId, setReviewingId] = useState<number | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await service.list({
        page,
        status: status || undefined,
        override: variant === 'admin' && needsMe ? 1 : undefined,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [service, variant, page, status, needsMe, toast]);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">{text.title}</h2>
        <p className="text-sm text-gray-500">{text.description}</p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-center gap-3 border-b border-gray-100 p-4">
          <select
            aria-label="Status"
            className="input w-auto min-w-40"
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
          >
            <option value="">All statuses</option>
            {(Object.keys(statusLabels) as ScheduleBatchStatus[]).map((s) => (
              <option key={s} value={s}>{statusLabels[s]}</option>
            ))}
          </select>

          {variant === 'admin' && (
            <label className="flex items-center gap-2 text-sm text-gray-600">
              <input
                type="checkbox"
                checked={needsMe}
                onChange={(e) => {
                  setNeedsMe(e.target.checked);
                  setPage(1);
                }}
                className="h-4 w-4 rounded border-gray-300 text-red-600"
              />
              Waiting for my override
            </label>
          )}
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Department / unit</th>
                <th className="px-4 py-3">Period</th>
                <th className="px-4 py-3">Requested by</th>
                <th className="px-4 py-3">Employees</th>
                <th className="px-4 py-3">Status</th>
                <th className="w-24 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={6} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((batch) => (
                  <tr key={batch.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="px-4 py-3 font-medium text-gray-900">{target(batch)}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                      {formatDate(batch.period_start)} – {formatDate(batch.period_end)}
                    </td>
                    <td className="px-4 py-3">
                      <p className="text-gray-900">{batch.creator?.full_name ?? '—'}</p>
                      <p className="text-xs text-gray-500">{roleLabel(batch.creator?.user_role)}</p>
                    </td>
                    <td className="px-4 py-3 text-gray-600">{batch.employee_schedules_count ?? 0}</td>
                    <td className="px-4 py-3"><StatusPill status={batch.status} /></td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end">
                        <button
                          type="button"
                          title={batch.can_review ? 'Review' : 'View'}
                          aria-label={batch.can_review ? 'Review' : 'View'}
                          onClick={() => setReviewingId(batch.id)}
                          className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                        >
                          <Eye className="h-4 w-4" />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              ) : (
                <tr><td colSpan={6} className="px-4 py-10 text-center text-gray-400">No schedule requests found.</td></tr>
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

      <Modal open={reviewingId !== null} title="Schedule request" size="lg" onClose={() => setReviewingId(null)}>
        {reviewingId !== null && (
          <ReviewModal
            key={reviewingId}
            service={service}
            variant={variant}
            batchId={reviewingId}
            onClose={() => setReviewingId(null)}
            onChanged={load}
          />
        )}
      </Modal>
    </div>
  );
}