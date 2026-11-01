import { ArrowLeft } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Button from '../../components/Button/Button';
import PeriodFormModal from '../../components/payroll/PeriodFormModal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { auditLabels, formatDate, periodTypeLabels } from '../../lib/payrollPeriod';
import { payrollPeriodService } from '../../services/payrollPeriodService';
import type { PeriodDetail } from '../../types/payrollPeriod';
import { StatusBadge } from './PayrollPeriods';

function Field({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <div className="text-xs text-gray-500">{label}</div>
      <div className="mt-0.5 text-sm font-medium text-gray-900">{value}</div>
    </div>
  );
}

export default function PayrollPeriodDetail() {
  const { periodId } = useParams();
  const id = Number(periodId);
  const toast = useToast();

  const [period, setPeriod] = useState<PeriodDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [editOpen, setEditOpen] = useState(false);
  const [acting, setActing] = useState(false);

  const load = useCallback(async () => {
    try {
      setPeriod((await payrollPeriodService.show(id)).data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [id, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function act(kind: 'open' | 'close') {
    setActing(true);
    try {
      const res = kind === 'open' ? await payrollPeriodService.open(id) : await payrollPeriodService.close(id);
      toast.success(res.message);
      await load();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setActing(false);
    }
  }

  if (loading) return <div className="py-10 text-center text-gray-400">Loading...</div>;
  if (!period) return <div className="py-10 text-center text-gray-400">Payroll period not found.</div>;

  return (
    <div>
      <Link to="/payroll/periods" className="mb-4 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-900">
        <ArrowLeft className="h-4 w-4" />
        Payroll Periods
      </Link>

      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">
            {formatDate(period.period_start)} to {formatDate(period.period_end)}
          </h2>
          <div className="mt-1"><StatusBadge status={period.status} /></div>
        </div>
        <div className="flex gap-2">
          {period.can_edit && (
            <Button variant="secondary" onClick={() => setEditOpen(true)}>Change dates</Button>
          )}
          {period.can_open && <Button loading={acting} onClick={() => act('open')}>Open period</Button>}
          {period.can_close && <Button loading={acting} onClick={() => act('close')}>Close period</Button>}
        </div>
      </div>

      <div className="mb-6 grid gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:grid-cols-4">
        <Field label="Type" value={periodTypeLabels[period.period_type]} />
        <Field label="Period start" value={formatDate(period.period_start)} />
        <Field label="Period end" value={formatDate(period.period_end)} />
        <Field label="Pay date" value={formatDate(period.pay_date)} />
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="border-b border-gray-100 px-5 py-3 text-sm font-semibold">History</div>
        {period.history.length ? (
          <ul className="divide-y divide-gray-100">
            {period.history.map((h) => (
              <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                <div>
                  <span className="font-medium text-gray-900">{auditLabels[h.action] ?? h.action}</span>
                  <span className="text-gray-500"> by {h.actor}</span>
                </div>
                <span className="text-xs text-gray-400">
                  {h.created_at ? new Date(h.created_at).toLocaleString('en-PH') : ''}
                </span>
              </li>
            ))}
          </ul>
        ) : (
          <div className="px-5 py-8 text-center text-sm text-gray-400">No activity yet.</div>
        )}
      </div>

      {editOpen && (
        <PeriodFormModal
          open
          editing={period}
          types={period.types}
          onClose={() => setEditOpen(false)}
          onSaved={() => {
            setEditOpen(false);
            load();
          }}
        />
      )}
    </div>
  );
}