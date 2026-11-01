import { Plus, Search } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Button from '../../components/Button/Button';
import AdjustmentFormModal from '../../components/payroll/AdjustmentFormModal';
import ReasonModal from '../../components/payroll/ReasonModal';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import { payrollAdjustmentService } from '../../services/payrollAdjustmentService';
import type { Adjustment, AdjustmentListData } from '../../types/payrollAdjustment';

const statusTones: Record<string, string> = {
  active: 'bg-green-50 text-green-700 ring-green-600/20',
  cancelled: 'bg-gray-100 text-gray-600 ring-gray-500/20',
  reversed: 'bg-amber-50 text-amber-700 ring-amber-600/20',
};

type Dialog =
  | { type: 'form'; editing: Adjustment | null }
  | { type: 'cancel'; adjustment: Adjustment }
  | { type: 'reverse'; adjustment: Adjustment }
  | null;

export default function Adjustments() {
  const toast = useToast();

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [periodId, setPeriodId] = useState('');
  const [kind, setKind] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);

  const [data, setData] = useState<AdjustmentListData | null>(null);
  const [loading, setLoading] = useState(true);
  const [dialog, setDialog] = useState<Dialog>(null);
  const [reversalPeriod, setReversalPeriod] = useState('');

  const load = useCallback(async () => {
    try {
      const res = await payrollAdjustmentService.list({
        search: debouncedSearch || undefined,
        period_id: periodId || undefined,
        kind: kind || undefined,
        status: status || undefined,
        page,
        per_page: 15,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [debouncedSearch, periodId, kind, status, page, toast]);

  useEffect(() => {
    load();
  }, [load]);

  const rows = data?.adjustments.data ?? [];
  const lastPage = data?.adjustments.last_page ?? 1;
  const options = data?.options;
  const openPeriods = options?.periods.filter((p) => p.editable) ?? [];

  function done() {
    setDialog(null);
    load();
  }

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Adjustments</h2>
          <p className="text-sm text-gray-500">
            One-time earnings, commissions, corrections and back pay, each with a reason. After a period is approved
            an adjustment is not edited: it is reversed in a period that is still open.
          </p>
        </div>
        {options && (
          <Button onClick={() => setDialog({ type: 'form', editing: null })} disabled={openPeriods.length === 0}>
            <Plus className="mr-1.5 h-4 w-4" />
            Add adjustment
          </Button>
        )}
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="min-w-56 flex-1 text-xs text-gray-500">
            Search
            <div className="relative mt-1">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
              <input
                className="input pl-9"
                placeholder="Name or employee ID"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                }}
              />
            </div>
          </label>
          <label className="text-xs text-gray-500">
            Period
            <select
              className="input mt-1 w-auto min-w-56"
              value={periodId}
              onChange={(e) => {
                setPeriodId(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All periods</option>
              {options?.periods.map((p) => (
                <option key={p.id} value={p.id}>
                  {formatDate(p.start)} to {formatDate(p.end)}
                </option>
              ))}
            </select>
          </label>
          <label className="text-xs text-gray-500">
            Kind
            <select
              className="input mt-1 w-auto min-w-32"
              value={kind}
              onChange={(e) => {
                setKind(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All</option>
              <option value="earning">Earning</option>
              <option value="deduction">Deduction</option>
            </select>
          </label>
          <label className="text-xs text-gray-500">
            Status
            <select
              className="input mt-1 w-auto min-w-32"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All</option>
              <option value="active">Active</option>
              <option value="cancelled">Cancelled</option>
              <option value="reversed">Reversed</option>
            </select>
          </label>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Employee</th>
                <th className="px-4 py-3">Period</th>
                <th className="px-4 py-3">Type</th>
                <th className="px-4 py-3 text-right">Amount</th>
                <th className="px-4 py-3">Reason</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : rows.length ? (
                rows.map((a) => (
                  <tr key={a.id} className="border-t border-gray-100 align-top hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <div className="font-medium text-gray-900">{a.full_name}</div>
                      <div className="text-xs text-gray-500">{a.employment_id}</div>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                      {formatDate(a.period.start)} to {formatDate(a.period.end)}
                      <div className="text-xs text-gray-400">{a.period.status}</div>
                    </td>
                    <td className="px-4 py-3 text-gray-600">
                      {a.type_name}
                      <div className="text-xs text-gray-400">
                        {a.kind === 'earning' ? 'Earning' : 'Deduction'}
                        {a.is_reversal ? ' · reversal' : ''}
                      </div>
                    </td>
                    <td
                      className={`whitespace-nowrap px-4 py-3 text-right font-medium ${
                        Number(a.amount) < 0 ? 'text-red-700' : 'text-gray-900'
                      }`}
                    >
                      {peso(a.amount)}
                    </td>
                    <td className="max-w-xs px-4 py-3 text-gray-600">{a.reason}</td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ring-1 ring-inset ${
                          statusTones[a.status]
                        }`}
                      >
                        {a.status}
                      </span>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">
                      <div className="flex justify-end gap-2">
                        {a.can_edit && (
                          <Button variant="secondary" onClick={() => setDialog({ type: 'form', editing: a })}>Edit</Button>
                        )}
                        {a.can_cancel && (
                          <Button variant="secondary" onClick={() => setDialog({ type: 'cancel', adjustment: a })}>Cancel</Button>
                        )}
                        {a.can_reverse && (
                          <Button variant="secondary" onClick={() => setDialog({ type: 'reverse', adjustment: a })}>Reverse</Button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              ) : (
                <tr><td colSpan={7} className="px-4 py-12 text-center text-gray-400">No adjustments yet.</td></tr>
              )}
            </tbody>
          </table>
        </div>

        {data && lastPage > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>
              Page {data.adjustments.current_page} of {lastPage} · {data.adjustments.total} adjustments
            </span>
            <div className="flex gap-2">
              <button
                className="rounded-lg border border-gray-200 px-3 py-1.5 transition hover:bg-gray-50 disabled:opacity-50"
                disabled={page <= 1}
                onClick={() => setPage((p) => p - 1)}
              >
                Previous
              </button>
              <button
                className="rounded-lg border border-gray-200 px-3 py-1.5 transition hover:bg-gray-50 disabled:opacity-50"
                disabled={page >= lastPage}
                onClick={() => setPage((p) => p + 1)}
              >
                Next
              </button>
            </div>
          </div>
        )}
      </div>

      {dialog?.type === 'form' && options && (
        <AdjustmentFormModal
          editing={dialog.editing}
          options={options}
          defaultPeriodId={periodId ? Number(periodId) : null}
          onClose={() => setDialog(null)}
          onSaved={done}
        />
      )}

      {dialog?.type === 'cancel' && (
        <ReasonModal
          title="Cancel adjustment"
          confirmLabel="Cancel adjustment"
          intro={`${dialog.adjustment.full_name}: ${peso(dialog.adjustment.amount)} (${dialog.adjustment.type_name}). It will no longer count in the payroll.`}
          onClose={() => setDialog(null)}
          onConfirm={async (reason) => {
            const res = await payrollAdjustmentService.cancel(dialog.adjustment.id, reason);
            toast.success(res.message);
            done();
          }}
        />
      )}

      {dialog?.type === 'reverse' && (
        <ReasonModal
          title="Reverse adjustment"
          confirmLabel="Reverse"
          intro={`${dialog.adjustment.full_name}: ${peso(dialog.adjustment.amount)} (${dialog.adjustment.type_name}). The original stays as paid; a negative adjustment is added to the period you choose.`}
          onClose={() => setDialog(null)}
          onConfirm={async (reason) => {
            const res = await payrollAdjustmentService.reverse(dialog.adjustment.id, {
              payroll_period_id: Number(reversalPeriod || openPeriods[0]?.id),
              reason,
            });
            toast.success(res.message);
            done();
          }}
        >
          <label className="block text-sm">
            <span className="mb-1 block text-gray-700">Period that takes the reversal</span>
            <select className="input" value={reversalPeriod || openPeriods[0]?.id || ''} onChange={(e) => setReversalPeriod(e.target.value)}>
              {openPeriods.map((p) => (
                <option key={p.id} value={p.id}>
                  {formatDate(p.start)} to {formatDate(p.end)} ({p.status})
                </option>
              ))}
            </select>
          </label>
        </ReasonModal>
      )}
    </div>
  );
}