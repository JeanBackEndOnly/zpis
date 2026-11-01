import { CalendarPlus, CalendarRange, Plus } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../components/Button/Button';
import GenerateYearModal from '../../components/payroll/GenerateYearModal';
import PeriodFormModal from '../../components/payroll/PeriodFormModal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatDate, periodTypeLabels, statusTones } from '../../lib/payrollPeriod';
import { payrollPeriodService } from '../../services/payrollPeriodService';
import type { PayrollPeriod, PeriodListData } from '../../types/payrollPeriod';

export function StatusBadge({ status }: { status: string }) {
  return (
    <span
      className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
        statusTones[status] ?? statusTones.Draft
      }`}
    >
      {status}
    </span>
  );
}

export default function PayrollPeriods() {
  const toast = useToast();

  const [year, setYear] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);

  const [data, setData] = useState<PeriodListData | null>(null);
  const [loading, setLoading] = useState(true);

  const [formOpen, setFormOpen] = useState(false);
  const [generateOpen, setGenerateOpen] = useState(false);
  const [busyId, setBusyId] = useState<number | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await payrollPeriodService.list({
        year: year || undefined,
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
  }, [year, status, page, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function openPeriod(p: PayrollPeriod) {
    setBusyId(p.id);
    try {
      const res = await payrollPeriodService.open(p.id);
      toast.success(res.message);
      await load();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusyId(null);
    }
  }

  const rows = data?.periods.data ?? [];
  const lastPage = data?.periods.last_page ?? 1;
  const types = data?.types ?? [];

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Payroll Periods</h2>
          <p className="text-sm text-gray-500">
            The cut-off dates and pay dates of each payroll. A period starts as a Draft, is opened for work, and is
            closed after it is released.
          </p>
        </div>
        <div className="flex gap-2">
          <Button variant="secondary" onClick={() => setGenerateOpen(true)}>
            <CalendarPlus className="mr-1.5 h-4 w-4" />
            Generate a year
          </Button>
          <Button onClick={() => setFormOpen(true)}>
            <Plus className="mr-1.5 h-4 w-4" />
            Add period
          </Button>
        </div>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="text-xs text-gray-500">
            Year
            <select
              className="input mt-1 w-auto min-w-32"
              value={year}
              onChange={(e) => {
                setYear(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All years</option>
              {data?.years.map((y) => (
                <option key={y} value={y}>{y}</option>
              ))}
            </select>
          </label>
          <label className="text-xs text-gray-500">
            Status
            <select
              className="input mt-1 w-auto min-w-40"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All statuses</option>
              {data?.statuses.map((s) => (
                <option key={s} value={s}>{s}</option>
              ))}
            </select>
          </label>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Period</th>
                <th className="px-4 py-3">Type</th>
                <th className="px-4 py-3">Pay date</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={5} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : rows.length ? (
                rows.map((p) => (
                  <tr key={p.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="whitespace-nowrap px-4 py-3">
                      <Link to={`/payroll/periods/${p.id}`} className="font-medium text-gray-900 hover:text-red-700">
                        {formatDate(p.period_start)} to {formatDate(p.period_end)}
                      </Link>
                    </td>
                    <td className="px-4 py-3 text-gray-600">{periodTypeLabels[p.period_type]}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(p.pay_date)}</td>
                    <td className="px-4 py-3"><StatusBadge status={p.status} /></td>
                    <td className="px-4 py-3 text-right">
                      {p.can_open && (
                        <Button variant="secondary" loading={busyId === p.id} onClick={() => openPeriod(p)}>
                          Open
                        </Button>
                      )}
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={5} className="px-4 py-12 text-center text-gray-400">
                    <CalendarRange className="mx-auto mb-2 h-6 w-6" />
                    No payroll periods yet. Add one or generate a year.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {data && lastPage > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>
              Page {data.periods.current_page} of {lastPage} · {data.periods.total} periods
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

      {formOpen && (
        <PeriodFormModal
          open
          editing={null}
          types={types}
          onClose={() => setFormOpen(false)}
          onSaved={() => {
            setFormOpen(false);
            load();
          }}
        />
      )}
      {generateOpen && (
        <GenerateYearModal
          open
          types={types}
          onClose={() => setGenerateOpen(false)}
          onSaved={() => {
            setGenerateOpen(false);
            load();
          }}
        />
      )}
    </div>
  );
}