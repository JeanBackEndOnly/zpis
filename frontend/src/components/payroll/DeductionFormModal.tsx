import { useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import EmployeePicker from './EmployeePicker';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import { deductionService } from '../../services/deductionService';
import type { ValidationErrors } from '../../types/api';
import type { Deduction, DeductionOptions } from '../../types/deduction';

interface Props {
  editing: Deduction | null;
  options: DeductionOptions;
  onClose: () => void;
  onSaved: () => void;
}

/** Add a deduction or loan, or change the installment amount of one. Mount it only while it is open. */
export default function DeductionFormModal({ editing, options, onClose, onSaved }: Props) {
  const toast = useToast();

  const [employee, setEmployee] = useState<{ id: number; label: string } | null>(null);
  const [typeId, setTypeId] = useState('');
  const [periodId, setPeriodId] = useState(String(options.periods[0]?.id ?? ''));
  const [reference, setReference] = useState(editing?.reference_no ?? '');
  const [total, setTotal] = useState('');
  const [installments, setInstallments] = useState('');
  const [amount, setAmount] = useState(editing?.installment_amount ?? '');
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [saving, setSaving] = useState(false);

  const type = options.types.find((t) => String(t.id) === typeId);
  const isLoan = editing ? editing.has_balance : !!type?.has_balance;

  // One installment, rounded up to the cent, as the server works it out
  const perInstallment =
    !editing && isLoan && Number(total) > 0 && Number(installments) > 0
      ? Math.ceil((Number(total) * 100) / Number(installments)) / 100
      : null;

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const res = editing
        ? await deductionService.update(editing.id, {
            monthly_amortization: amount,
            reference_no: reference || null,
          })
        : await deductionService.create({
            employee_id: employee?.id ?? 0,
            deduction_type_id: Number(typeId),
            start_period_id: Number(periodId),
            reference_no: reference || null,
            ...(isLoan
              ? { total_amount: total, installments: Number(installments) }
              : { monthly_amortization: amount }),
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
    <Modal open title={editing ? 'Change deduction' : 'Add deduction or loan'} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {!editing && (
          <>
            <FormField label="Employee" error={errors.employee_id?.[0]}>
              <EmployeePicker value={employee} onChange={setEmployee} />
            </FormField>
            <FormField label="Kind of deduction" error={errors.deduction_type_id?.[0]}>
              <select className="input" value={typeId} onChange={(e) => setTypeId(e.target.value)}>
                <option value="">Choose...</option>
                {options.types.map((t) => (
                  <option key={t.id} value={t.id}>
                    {t.name}
                    {t.has_balance ? ' (has a balance)' : ''}
                  </option>
                ))}
              </select>
            </FormField>
            <FormField label="Starts in period" error={errors.start_period_id?.[0]}>
              <select className="input" value={periodId} onChange={(e) => setPeriodId(e.target.value)}>
                {options.periods.map((p) => (
                  <option key={p.id} value={p.id}>
                    {formatDate(p.start)} to {formatDate(p.end)}
                  </option>
                ))}
              </select>
            </FormField>
          </>
        )}

        {isLoan && !editing && (
          <>
            <FormField label="Total amount (₱)" error={errors.total_amount?.[0]}>
              <input type="number" step="0.01" min="0" className="input" value={total} onChange={(e) => setTotal(e.target.value)} />
            </FormField>
            <FormField label="Number of installments (one per payroll period)" error={errors.installments?.[0]}>
              <input type="number" min="1" max="120" className="input" value={installments} onChange={(e) => setInstallments(e.target.value)} />
            </FormField>
            {perInstallment !== null && (
              <p className="text-sm text-gray-600">
                About {peso(perInstallment)} each period. The last installment is only what is left.
              </p>
            )}
          </>
        )}

        {!isLoan && (typeId !== '' || editing) && (
          <FormField label="Amount taken every period (₱)" error={errors.monthly_amortization?.[0]}>
            <input type="number" step="0.01" min="0" className="input" value={amount} onChange={(e) => setAmount(e.target.value)} />
          </FormField>
        )}

        {isLoan && editing && (
          <FormField label="Installment amount (₱)" error={errors.monthly_amortization?.[0]}>
            <input type="number" step="0.01" min="0" className="input" value={amount} onChange={(e) => setAmount(e.target.value)} />
          </FormField>
        )}

        <FormField label="Reference number (optional)" error={errors.reference_no?.[0]}>
          <input className="input" maxLength={50} value={reference} onChange={(e) => setReference(e.target.value)} />
        </FormField>

        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>{editing ? 'Save changes' : 'Add deduction'}</Button>
        </div>
      </form>
    </Modal>
  );
}