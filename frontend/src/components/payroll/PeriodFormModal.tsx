import { useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { payrollPeriodService } from '../../services/payrollPeriodService';
import type { ValidationErrors } from '../../types/api';
import type { PayrollPeriod, PeriodPayload, PeriodTypeOption } from '../../types/payrollPeriod';

interface Props {
  open: boolean;
  editing: PayrollPeriod | null;
  types: PeriodTypeOption[];
  onClose: () => void;
  onSaved: () => void;
}

const blank: PeriodPayload = { period_type: 'semi_monthly', period_start: '', period_end: '', pay_date: '' };

/** Add or change one payroll period. Mount it with a key so it starts fresh each time it opens. */
export default function PeriodFormModal({ open, editing, types, onClose, onSaved }: Props) {
  const toast = useToast();
  const [form, setForm] = useState<PeriodPayload>(
    editing
      ? {
          period_type: editing.period_type,
          period_start: editing.period_start,
          period_end: editing.period_end,
          pay_date: editing.pay_date,
        }
      : blank
  );
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [saving, setSaving] = useState(false);

  const set = (key: keyof PeriodPayload, value: string) => setForm((f) => ({ ...f, [key]: value }));

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const res = editing
        ? await payrollPeriodService.update(editing.id, form)
        : await payrollPeriodService.create(form);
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
    <Modal open={open} title={editing ? 'Change period dates' : 'Add payroll period'} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <FormField label="Period type" error={errors.period_type?.[0]}>
          <select className="input" value={form.period_type} onChange={(e) => set('period_type', e.target.value)}>
            {types.map((t) => (
              <option key={t.value} value={t.value}>{t.label}</option>
            ))}
          </select>
        </FormField>
        <FormField label="Period start" error={errors.period_start?.[0]}>
          <input type="date" className="input" value={form.period_start} onChange={(e) => set('period_start', e.target.value)} />
        </FormField>
        <FormField label="Period end" error={errors.period_end?.[0]}>
          <input type="date" className="input" value={form.period_end} onChange={(e) => set('period_end', e.target.value)} />
        </FormField>
        <FormField label="Pay date" error={errors.pay_date?.[0]}>
          <input type="date" className="input" value={form.pay_date} onChange={(e) => set('pay_date', e.target.value)} />
        </FormField>
        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>{editing ? 'Save changes' : 'Add period'}</Button>
        </div>
      </form>
    </Modal>
  );
}