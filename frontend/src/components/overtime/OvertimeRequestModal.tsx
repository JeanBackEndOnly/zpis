import { useState, type FormEvent } from 'react';
import { toIso } from '../../lib/dateRange';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { formatHours, previewHours } from '../../lib/overtime';
import { overtimeRequestService } from '../../services/overtimeRequestService';
import type { ValidationErrors } from '../../types/api';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';

interface Props {
  open: boolean;
  onClose: () => void;
  onSubmitted: (message: string) => void;
}

const DAYS_BACK = 30;
const DAYS_FORWARD = 30;

const shiftDays = (days: number) => {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return toIso(date);
};

export default function OvertimeRequestModal({ open, onClose, onSubmitted }: Props) {
  const [date, setDate] = useState('');
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState<ValidationErrors>({});
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  const hours = previewHours(start, end);

  function reset() {
    setDate('');
    setStart('');
    setEnd('');
    setReason('');
    setErrors({});
    setError('');
  }

  function close() {
    reset();
    onClose();
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    setError('');

    try {
      const res = await overtimeRequestService.create({
        overtime_date: date,
        start_time: start,
        end_time: end,
        reason: reason.trim(),
      });
      reset();
      onSubmitted(res.message);
    } catch (err) {
      const validation = getValidationErrors(err);
      if (Object.keys(validation).length) setErrors(validation);
      else setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open={open} title="Request Overtime" onClose={close}>
      <form onSubmit={handleSubmit}>
        {error && <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}

        <FormField label="Overtime date" error={errors.overtime_date?.[0]}>
          <input
            className="input"
            type="date"
            value={date}
            min={shiftDays(-DAYS_BACK)}
            max={shiftDays(DAYS_FORWARD)}
            onChange={(e) => setDate(e.target.value)}
            required
          />
        </FormField>

        <div className="grid gap-x-4 sm:grid-cols-2">
          <FormField label="Start time" error={errors.start_time?.[0]}>
            <input className="input" type="time" value={start} onChange={(e) => setStart(e.target.value)} required />
          </FormField>
          <FormField
            label="End time"
            error={errors.end_time?.[0]}
            hint="An end time earlier than the start time means the overtime goes past midnight."
          >
            <input className="input" type="time" value={end} onChange={(e) => setEnd(e.target.value)} required />
          </FormField>
        </div>

        {hours !== null && (
          <p className="-mt-1 mb-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">
            Total overtime: <span className="font-semibold text-gray-900">{formatHours(hours)}</span>
          </p>
        )}

        <FormField label="Reason" error={errors.reason?.[0]}>
          <textarea
            className="input min-h-24 resize-y"
            value={reason}
            maxLength={500}
            onChange={(e) => setReason(e.target.value)}
            required
          />
        </FormField>

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={close}>Cancel</Button>
          <Button type="submit" loading={saving}>Submit request</Button>
        </div>
      </form>
    </Modal>
  );
}