import { Plus, Search } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import DeductionFormModal from '../../components/payroll/DeductionFormModal';
import ReasonModal from '../../components/payroll/ReasonModal';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import { deductionService } from '../../services/deductionService';
import type { Deduction, DeductionDetail, DeductionListData } from '../../types/deduction';

const statusTones: Record<string, string> = {
  active: 'bg-green-50 text-green-700 ring-green-600/20',
  paused: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  completed: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  cancelled: 'bg-gray-100 text-gray-600 ring-gray-500/20',
};

type Dialog =
  | { type: 'form'; editing: Deduction | null }
  | { type: 'cancel'; deduction: Deduction }
  | { type: 'ledger'; deduction: Deduction }
  | null;

function LedgerModal({ deduction, onClose }: { deduction: Deduction; onClose: () => void }) {
  const toast = useToast();
  const [detail, setDetail] = useState<DeductionDetail | null>(null);

  useEffect(() => {
    deductionService
      .show(deduction.id)
      .then((res) => setDetail(res.data))
      .catch((err) => toast.error(getErrorMessage(err)));
  }, [deduction.id, toast]);

  return (
    <Modal open title={`${deduction.type_name}: ${deduction.full_name}`} size="lg" onClose={onClose}>
      {!detail ? (
        <div className="py-8 text-center text-gray-400">Loading...</div>
      ) : (
        <div className="space-y-5 text-sm">
          <div className="grid grid-cols-3 gap-3">
            <div>
              <div className="text-xs text-gray-500">Total</div>
              <div className="font-medium">{detail.total_amount ? peso(detail.total_amount) : 'No balance'}</div>
            </div>
            <div>
              <div className="text-xs text-gray-500">Each period</div>
              <div className="font-medium">{peso(detail.installment_amount)}</div>
            </div>
            <div>
              <div className="text-xs text-gray-500">Balance</div>
              <div className="font-medium">{detail.has_balance ? peso(detail.remaining_balance) : '—'}</div>
            </div>
          </div>

          <div>
            <h4 className="mb-2 font-semibold">Ledger</h4>
            {detail.ledger.length ? (
              <table className="w-full text-left">
                <thead className="text-xs text-gray-500">
                  <tr>
                    <th className="py-1">Period</th>
                    <th className="py-1 text-right">Taken</th>
                    <th className="py-1 text-right">Balance after</th>
                  </tr>
                </thead>
                <tbody>
                  {detail.ledger.map((l) => (
                    <tr key={l.id} className={`border-t border-gray-100 ${l.reversed ? 'text-gray-400 line-through' : ''}`}>
                      <td className="py-1.5">{formatDate(l.period_start)} to {formatDate(l.period_end)}</td>
                      <td className="py-1.5 text-right">{peso(l.amount)}</td>
                      <td className="py-1.5 text-right">{detail.has_balance ? peso(l.balance_after) : '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : (
              <p className="text-gray-400">Nothing has been taken yet.</p>
            )}
          </div>

          {detail.schedule.length > 0 && (
            <div>
              <h4 className="mb-2 font-semibold">Installments still to come</h4>
              <table className="w-full text-left">
                <thead className="text-xs text-gray-500">
                  <tr>
                    <th className="py-1">No.</th>
                    <th className="py-1 text-right">Amount</th>
                    <th className="py-1 text-right">Balance after</th>
                  </tr>
                </thead>
                <tbody>
                  {detail.schedule.map((s) => (
                    <tr key={s.no} className="border-t border-gray-100">
                      <td className="py-1.5">{s.no}</td>
                      <td className="py-1.5 text-right">{peso(s.amount)}</td>
                      <td className="py-1.5 text-right">{peso(s.balance_after)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}
    </Modal>
  );
}

export default function Deductions() {
  const toast = useToast();

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);

  const [data, setData] = useState<DeductionListData | null>(null);
  const [loading, setLoading] = useState(true);
  const [dialog, setDialog] = useState<Dialog>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await deductionService.list({
        search: debouncedSearch || undefined,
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
  }, [debouncedSearch, status, page, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function toggle(d: Deduction) {
    setBusyId(d.id);
    try {
      const res = d.can_pause ? await deductionService.pause(d.id) : await deductionService.resume(d.id);
      toast.success(res.message);
      await load();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusyId(null);
    }
  }

  function done() {
    setDialog(null);
    load();
  }

  const rows = data?.deductions.data ?? [];
  const lastPage = data?.deductions.last_page ?? 1;

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Deductions and Loans</h2>
          <p className="text-sm text-gray-500">
            Recurring deductions and loans with a balance. One installment is taken each payroll period, in the
            priority order set in Payroll Tables, and the last one is only what is left.
          </p>
        </div>
        {data && (
          <Button onClick={() => setDialog({ type: 'form', editing: null })} disabled={data.options.periods.length === 0}>
            <Plus className="mr-1.5 h-4 w-4" />
            Add deduction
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
            Status
            <select
              className="input mt-1 w-auto min-w-36"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All</option>
              {data?.statuses.map((s) => (
                <option key={s} value={s} className="capitalize">{s}</option>
              ))}
            </select>
          </label>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Employee</th>
                <th className="px-4 py-3">Deduction</th>
                <th className="px-4 py-3 text-right">Total</th>
                <th className="px-4 py-3 text-right">Each period</th>
                <th className="px-4 py-3 text-right">Balance</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : rows.length ? (
                rows.map((d) => (
                  <tr key={d.id} className="border-t border-gray-100 align-top hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <div className="font-medium text-gray-900">{d.full_name}</div>
                      <div className="text-xs text-gray-500">{d.employment_id}</div>
                    </td>
                    <td className="px-4 py-3 text-gray-600">
                      {d.type_name}
                      <div className="text-xs text-gray-400">
                        {d.reference_no ? `Ref ${d.reference_no}` : ''}
                        {d.start_period ? `${d.reference_no ? ' · ' : ''}from ${formatDate(d.start_period.start)}` : ''}
                      </div>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{d.total_amount ? peso(d.total_amount) : '—'}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">
                      {peso(d.installment_amount)}
                      {d.installments ? <div className="text-xs text-gray-400">{d.installments} installments</div> : null}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right font-medium">
                      {d.has_balance ? peso(d.remaining_balance) : '—'}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium capitalize ring-1 ring-inset ${
                          statusTones[d.status]
                        }`}
                      >
                        {d.status}
                      </span>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">
                      <div className="flex justify-end gap-2">
                        <Button variant="secondary" onClick={() => setDialog({ type: 'ledger', deduction: d })}>Ledger</Button>
                        {d.can_edit && (
                          <Button variant="secondary" onClick={() => setDialog({ type: 'form', editing: d })}>Edit</Button>
                        )}
                        {(d.can_pause || d.can_resume) && (
                          <Button variant="secondary" loading={busyId === d.id} onClick={() => toggle(d)}>
                            {d.can_pause ? 'Pause' : 'Resume'}
                          </Button>
                        )}
                        {d.can_cancel && (
                          <Button variant="secondary" onClick={() => setDialog({ type: 'cancel', deduction: d })}>Cancel</Button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              ) : (
                <tr><td colSpan={7} className="px-4 py-12 text-center text-gray-400">No deductions yet.</td></tr>
              )}
            </tbody>
          </table>
        </div>

        {data && lastPage > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>
              Page {data.deductions.current_page} of {lastPage} · {data.deductions.total} deductions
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

      {dialog?.type === 'form' && data && (
        <DeductionFormModal editing={dialog.editing} options={data.options} onClose={() => setDialog(null)} onSaved={done} />
      )}

      {dialog?.type === 'cancel' && (
        <ReasonModal
          title="Cancel deduction"
          confirmLabel="Cancel deduction"
          intro={`${dialog.deduction.full_name}: ${dialog.deduction.type_name}. Nothing more will be taken. The ledger stays.`}
          onClose={() => setDialog(null)}
          onConfirm={async (reason) => {
            const res = await deductionService.cancel(dialog.deduction.id, reason);
            toast.success(res.message);
            done();
          }}
        />
      )}

      {dialog?.type === 'ledger' && <LedgerModal deduction={dialog.deduction} onClose={() => setDialog(null)} />}
    </div>
  );
}