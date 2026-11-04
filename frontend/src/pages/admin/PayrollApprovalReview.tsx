import { AlertTriangle, ArrowLeft } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import PayrollBreakdownModal from '../../components/payroll/PayrollBreakdownModal';
import RemarkModal from '../../components/payroll/RemarkModal';
import { RunResultsTable, RunTotalsCards } from '../../components/payroll/RunResults';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatDate, formatRange, statusTones } from '../../lib/payrollPeriod';
import { payrollApprovalService } from '../../services/payrollApprovalService';
import type { ApprovalDetail } from '../../types/payrollRun';

type Action = 'approve' | 'reject' | 'release' | 'reopen';

function Info({ label, value, note }: { label: string; value: string | null; note?: string | null }) {
  return (
    <div>
      <div className="text-xs text-gray-500">{label}</div>
      <div className="mt-0.5 text-sm font-medium text-gray-900">{value ?? '—'}</div>
      {note && <div className="text-xs text-gray-500">{note}</div>}
    </div>
  );
}

const when = (value: string | null) => (value ? new Date(value).toLocaleString() : null);

// Review of one payroll run (payroll step A4, Admin): totals, per-employee results, approve, reject, release, reopen.
export default function PayrollApprovalReview() {
  const { periodId } = useParams();
  const id = Number(periodId);
  const toast = useToast();

  const [data, setData] = useState<ApprovalDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [tableLoading, setTableLoading] = useState(false);

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [flaggedOnly, setFlaggedOnly] = useState(false);
  const [page, setPage] = useState(1);

  const [action, setAction] = useState<Action | null>(null);
  const [viewId, setViewId] = useState<number | null>(null);

  const load = useCallback(
    async (quiet = false) => {
      if (quiet) setTableLoading(true);

      try {
        const res = await payrollApprovalService.show(id, {
          employee: debouncedSearch || undefined,
          flagged: flaggedOnly ? 1 : undefined,
          page,
        });
        setData(res.data);
      } catch (err) {
        toast.error(getErrorMessage(err));
      } finally {
        setLoading(false);
        setTableLoading(false);
      }
    },
    [id, debouncedSearch, flaggedOnly, page, toast],
  );

  useEffect(() => {
    load(true);
  }, [load]);

  if (loading) return <div className="py-10 text-center text-gray-400">Loading...</div>;
  if (!data) return <div className="py-10 text-center text-gray-400">Payroll run not found.</div>;

  const { approval, run } = data;
  const canAct = approval.can.approve || approval.can.reject || approval.can.release || approval.can.reopen;

  // Run an action, then show the fresh state of the run
  async function done(promise: Promise<{ message: string }>) {
    const res = await promise;
    toast.success(res.message);
    setAction(null);
    setPage(1);
    await load(true);
  }

  return (
    <div>
      <Link to="/admin/payroll-approvals" className="mb-4 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
        <ArrowLeft className="h-4 w-4" />
        Payroll Approvals
      </Link>

      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <div className="flex flex-wrap items-center gap-3">
            <h2 className="text-2xl font-semibold tracking-tight">{formatRange(approval.period_start, approval.period_end)}</h2>
            <span
              className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
                statusTones[approval.status] ?? ''
              }`}
            >
              {approval.status}
            </span>
          </div>
          {approval.pay_date && <p className="text-sm text-gray-500">Pay date {formatDate(approval.pay_date)}</p>}
        </div>

        {canAct && (
          <div className="flex flex-wrap gap-2">
            {approval.can.reject && (
              <Button variant="danger" onClick={() => setAction('reject')}>
                Reject
              </Button>
            )}
            {approval.can.approve && <Button onClick={() => setAction('approve')}>Approve</Button>}
            {approval.can.release && (
              <Button variant="success" onClick={() => setAction('release')}>
                Release payroll
              </Button>
            )}
            {approval.can.reopen && (
              <Button variant="danger" onClick={() => setAction('reopen')}>
                Reopen period
              </Button>
            )}
          </div>
        )}
      </div>

      {approval.blocked_reason && (
        <p className="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">{approval.blocked_reason}</p>
      )}

      {/* Who did what, and the remarks */}
      <div className="mb-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Info label="Prepared by" value={approval.prepared_by} />
          <Info label="Submitted by" value={approval.submitted_by} note={when(approval.submitted_at)} />
          <Info label="Approved by" value={approval.approved_by} note={when(approval.approved_at)} />
          <Info label="Released by" value={approval.released_by} note={when(approval.released_at)} />
        </div>

        {approval.approval_remark && (
          <p className="mt-4 text-sm text-gray-700">
            <span className="font-medium">Approval remark:</span> {approval.approval_remark}
          </p>
        )}
        {approval.rejection_remark && (
          <p className="mt-2 text-sm text-gray-700">
            <span className="font-medium">Last rejection remark:</span> {approval.rejection_remark}
          </p>
        )}
        {approval.reopened_by && (
          <p className="mt-2 text-sm text-gray-700">
            <span className="font-medium">
              Reopened by {approval.reopened_by} on {when(approval.reopened_at)}:
            </span>{' '}
            {approval.reopen_reason}
          </p>
        )}
      </div>

      <div className="space-y-4">
        <RunTotalsCards totals={run.totals} comparison={run.comparison} />

        <div className="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-gray-600">
          <span>{run.summary.computed} computed</span>
          {run.summary.held > 0 && <span>{run.summary.held} on hold (not in the totals)</span>}
          {run.summary.with_flags > 0 && <span className="text-amber-700">{run.summary.with_flags} with flags</span>}
          {run.summary.with_errors > 0 && <span className="text-red-700">{run.summary.with_errors} with errors</span>}
        </div>

        {run.not_computed.length > 0 && (
          <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm">
            <h3 className="mb-2 flex items-center gap-2 font-semibold text-amber-900">
              <AlertTriangle className="h-4 w-4" />
              {run.not_computed.length} employee{run.not_computed.length === 1 ? '' : 's'} are not in this run
            </h3>
            <ul className="max-h-40 space-y-1 overflow-y-auto text-amber-900">
              {run.not_computed.map((e) => (
                <li key={e.employee_id}>
                  <span className="font-medium">{e.full_name}</span>
                  <span className="text-amber-700"> ({e.employment_id ?? 'no ID'})</span>: {e.reason}
                </li>
              ))}
            </ul>
          </div>
        )}

        <div className="flex flex-wrap items-end gap-3">
          <input
            className="input w-full max-w-xs"
            placeholder="Search name or employee ID"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
          <label className="flex items-center gap-2 pb-2 text-sm text-gray-600">
            <input
              type="checkbox"
              checked={flaggedOnly}
              onChange={(e) => {
                setFlaggedOnly(e.target.checked);
                setPage(1);
              }}
              className="h-4 w-4 rounded border-gray-300 text-red-600"
            />
            Flagged only
          </label>
        </div>

        <RunResultsTable
          rows={run.rows.data}
          loading={tableLoading}
          page={run.rows.page}
          perPage={run.rows.per_page}
          total={run.rows.total}
          onPage={setPage}
          onView={(row) => setViewId(row.id)}
        />
      </div>

      {viewId !== null && (
        <PayrollBreakdownModal detailId={viewId} load={payrollApprovalService.breakdown} onClose={() => setViewId(null)} />
      )}

      {action === 'approve' && (
        <RemarkModal
          title="Approve this payroll run"
          confirmLabel="Approve"
          label="Remark"
          intro="Approving locks the attendance of this period. You can release the payroll right after."
          onConfirm={(remark) => done(payrollApprovalService.approve(id, remark))}
          onClose={() => setAction(null)}
        />
      )}

      {action === 'reject' && (
        <RemarkModal
          title="Reject this payroll run"
          confirmLabel="Reject"
          label="Remark for Payroll"
          intro="The run goes back to Payroll, who can correct, recompute and submit it again."
          required
          minLength={5}
          danger
          onConfirm={(remark) => done(payrollApprovalService.reject(id, remark))}
          onClose={() => setAction(null)}
        />
      )}

      {action === 'reopen' && (
        <RemarkModal
          title="Reopen this released period"
          confirmLabel="Reopen"
          label="Reason"
          intro="Reopening reverses the loan and deduction balances taken at release and sends the run back to Payroll. It is logged as an override."
          required
          minLength={10}
          danger
          onConfirm={(reason) => done(payrollApprovalService.reopen(id, reason))}
          onClose={() => setAction(null)}
        />
      )}

      <Modal open={action === 'release'} title="Release the payroll" onClose={() => setAction(null)}>
        <ReleaseConfirm
          count={run.totals.employees}
          onCancel={() => setAction(null)}
          onConfirm={() => done(payrollApprovalService.release(id))}
        />
      </Modal>
    </div>
  );
}

function ReleaseConfirm({
  count,
  onConfirm,
  onCancel,
}: {
  count: number;
  onConfirm: () => Promise<void>;
  onCancel: () => void;
}) {
  const toast = useToast();
  const [saving, setSaving] = useState(false);

  async function confirm() {
    setSaving(true);

    try {
      await onConfirm();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="space-y-4 text-sm text-gray-600">
      <p>
        Releasing locks the period, reduces the loan balances, publishes {count} payslip{count === 1 ? '' : 's'} and
        notifies the employees. Only a reopen with a reason can undo it.
      </p>
      <div className="flex justify-end gap-2 pt-2">
        <Button variant="secondary" onClick={onCancel}>
          Back
        </Button>
        <Button variant="success" loading={saving} onClick={confirm}>
          Release payroll
        </Button>
      </div>
    </div>
  );
}