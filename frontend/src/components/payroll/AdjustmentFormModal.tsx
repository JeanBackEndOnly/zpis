import { useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import EmployeePicker from './EmployeePicker';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { formatDate } from '../../lib/payrollPeriod';
import { payrollAdjustmentService } from '../../services/payrollAdjustmentService';
import type { ValidationErrors } from '../../types/api';
import type { Adjustment, AdjustmentKind, AdjustmentOptions } from '../../types/payrollAdjustment';

interface Props {
  editing: Adjustment | null;
  options: AdjustmentOptions;
  defaultPeriodId: number | null;
  onClose: () => void;
  onSaved: () => void;
}

/** Add an adjustment, or change the amount and reason of one. Mount it only while it is open. */
export default function AdjustmentFormModal({ editing, options, defaultPeriodId, onClose, onSaved }: Props) {
  const toast = useToast();
  const editablePeriods = options.periods.filter((p) => p.editable);

  // Use the filtered period only when it can still take adjustments; otherwise the first editable one
  const initialPeriodId =
    defaultPeriodId !== null && editablePeriods.some((p) => p.id === defaultPeriodId)
      ? defaultPeriodId
      : editablePeriods[0]?.id ?? '';

  const [employee, setEmployee] = useState<{ id: number; label: string } | null>(
    editing ? { id: editing.employee_id, label: `${editing.full_name} (${editing.employment_id})` } : null
  );
  const [periodId, setPeriodId] = useState(String(initialPeriodId));
  const [kind, setKind] = useState<AdjustmentKind>(editing?.kind ?? 'earning');
  const [typeId, setTypeId] = useState('');
  const [amount, setAmount] = useState(editing?.amount ?? '');
  const [reason, setReason] = useState(editing?.reason ?? '');
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [saving, setSaving] = useState(false);

  const types = kind === 'earning' ? options.earning_types : options.deduction_types;
  const noEditablePeriod = !editing && editablePeriods.length === 0;

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const res = editing
        ? await payrollAdjustmentService.update(editing.id, { amount, reason })
        : await payrollAdjustmentService.create({
            employee_id: employee?.id ?? 0,
            payroll_period_id: Number(periodId),
            kind,
            earning_type_id: kind === 'earning' ? Number(typeId) || null : null,
            deduction_type_id: kind === 'deduction' ? Number(typeId) || null : null,
            amount,
            reason,
          });
      toast.success(res.message);
      onSaved();
    } catch (err) {
      setErrors(getValidationErrors(err));
      toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open title={editing ? 'Change adjustment' : 'Add adjustment'} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {noEditablePeriod && (
          <p className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            There is no payroll period that is still Draft, Open or Computed. Create or reopen a period first, then add the adjustment.
          </p>
        )}
        {!editing && (
          <>
            <FormField label="Employee" error={errors.employee_id?.[0]}>
              <EmployeePicker value={employee} onChange={setEmployee} />
            </FormField>
            <FormField label="Payroll period" error={errors.payroll_period_id?.[0]}>
              <select className="input" value={periodId} onChange={(e) => setPeriodId(e.target.value)}>
                {editablePeriods.map((p) => (
                  <option key={p.id} value={p.id}>
                    {formatDate(p.start)} to {formatDate(p.end)} ({p.status})
                  </option>
                ))}
              </select>
            </FormField>
            <FormField label="Kind" error={errors.kind?.[0]}>
              <select
                className="input"
                value={kind}
                onChange={(e) => {
                  setKind(e.target.value as AdjustmentKind);
                  setTypeId('');
                }}
              >
                <option value="earning">Earning (commission, back pay, correction)</option>
                <option value="deduction">Deduction (one time)</option>
              </select>
            </FormField>
            <FormField
              label={kind === 'earning' ? 'Earning type' : 'Deduction type'}
              error={errors.earning_type_id?.[0] ?? errors.deduction_type_id?.[0]}
            >
              <select className="input" value={typeId} onChange={(e) => setTypeId(e.target.value)}>
                <option value="">Choose...</option>
                {types.map((t) => (
                  <option key={t.id} value={t.id}>{t.name}</option>
                ))}
              </select>
            </FormField>
          </>
        )}
        <FormField label="Amount (₱)" error={errors.amount?.[0]}>
          <input type="number" step="0.01" min="0" className="input" value={amount} onChange={(e) => setAmount(e.target.value)} />
        </FormField>
        <FormField label="Reason" error={errors.reason?.[0]}>
          <textarea className="input min-h-20" maxLength={255} value={reason} onChange={(e) => setReason(e.target.value)} />
        </FormField>
        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving} disabled={noEditablePeriod}>{editing ? 'Save changes' : 'Add adjustment'}</Button>
        </div>
      </form>
    </Modal>
  );
}