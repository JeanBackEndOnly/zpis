import { useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { payrollPeriodService } from '../../services/payrollPeriodService';
import type { ValidationErrors } from '../../types/api';
import type { PeriodType, PeriodTypeOption } from '../../types/payrollPeriod';

interface Props {
  open: boolean;
  types: PeriodTypeOption[];
  onClose: () => void;
  onSaved: () => void;
}

/** Create every period of a year as Drafts. Mount it with a key so it starts fresh each time it opens. */
export default function GenerateYearModal({ open, types, onClose, onSaved }: Props) {
  const toast = useToast();
  const [year, setYear] = useState(String(new Date().getFullYear() + 1));
  const [type, setType] = useState<PeriodType>('semi_monthly');
  const [offset, setOffset] = useState('');
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [saving, setSaving] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const res = await payrollPeriodService.generate({
        year: Number(year),
        period_type: type,
        pay_day_offset: offset === '' ? undefined : Number(offset),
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
    <Modal open={open} title="Generate a year of periods" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <p className="text-sm text-gray-500">
          Creates every period of the year as a Draft. The first cut-off day and the pay date delay come from Payroll
          Settings. Periods that overlap an existing one are skipped.
        </p>
        <FormField label="Year" error={errors.year?.[0]}>
          <input type="number" className="input" value={year} onChange={(e) => setYear(e.target.value)} />
        </FormField>
        <FormField label="Period type" error={errors.period_type?.[0]}>
          <select className="input" value={type} onChange={(e) => setType(e.target.value as PeriodType)}>
            {types.map((t) => (
              <option key={t.value} value={t.value}>{t.label}</option>
            ))}
          </select>
        </FormField>
        <FormField label="Days from period end to pay date (optional)" error={errors.pay_day_offset?.[0]}>
          <input
            type="number"
            min={0}
            max={15}
            className="input"
            placeholder="Use the setting"
            value={offset}
            onChange={(e) => setOffset(e.target.value)}
          />
        </FormField>
        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>Generate</Button>
        </div>
      </form>
    </Modal>
  );
}