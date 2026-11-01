import { useState, type FormEvent } from 'react';
import { attendanceStatusLabels } from '../../lib/attendance';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { fullName } from '../../lib/leave';
import type { AttendanceUpdatePayload } from '../../services/hr/attendanceService';
import type { AttendanceLog, AttendanceStatus } from '../../types/attendance';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';

const statuses = Object.keys(attendanceStatusLabels) as AttendanceStatus[];

// "08:02:11" -> "08:02" (the value an <input type="time"> understands)
const toInputTime = (value: string | null) => (value ? value.slice(0, 5) : '');

interface FormProps {
  log: AttendanceLog;
  onClose: () => void;
  onSave: (id: number, payload: AttendanceUpdatePayload) => Promise<void>;
}

function EditForm({ log, onClose, onSave }: FormProps) {
  const info = log.employee_information;

  const [timeIn, setTimeIn] = useState(toInputTime(log.time_in));
  const [timeOutAm, setTimeOutAm] = useState(toInputTime(log.time_out_am));
  const [timeInPm, setTimeInPm] = useState(toInputTime(log.time_in_pm));
  const [timeOut, setTimeOut] = useState(toInputTime(log.time_out));
  const [status, setStatus] = useState<AttendanceStatus | ''>(log.attendance_status ?? '');
  const [lateMinutes, setLateMinutes] = useState(String(log.late_minutes ?? 0));
  const [undertimeMinutes, setUndertimeMinutes] = useState(String(log.undertime_minutes ?? 0));
  const [remark, setRemark] = useState('');

  const [errors, setErrors] = useState<Record<string, string>>({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  function validate() {
    const next: Record<string, string> = {};

    if (!timeIn) next.time_in = 'The time in is required.';
    if (timeOutAm && timeOutAm < timeIn) next.time_out_am = 'The break time out cannot be earlier than the time in.';
    if (timeInPm && !timeOutAm) next.time_in_pm = 'Enter the break time out first.';
    else if (timeInPm && timeOutAm && timeInPm < timeOutAm) {
      next.time_in_pm = 'The time in after break cannot be earlier than the break time out.';
    }
    if (!status) next.attendance_status = 'Please choose a status.';

    const late = Number(lateMinutes);
    if (lateMinutes === '' || !Number.isInteger(late) || late < 0 || late > 1440) {
      next.late_minutes = 'Enter whole minutes from 0 to 1440.';
    }

    const undertime = Number(undertimeMinutes);
    if (undertimeMinutes === '' || !Number.isInteger(undertime) || undertime < 0 || undertime > 1440) {
      next.undertime_minutes = 'Enter whole minutes from 0 to 1440.';
    }

    if (!remark.trim()) {
      next.edit_remark = 'A remark is required (for example: biometric error or personal reason).';
    } else if (remark.trim().length > 255) {
      next.edit_remark = 'The remark may not be longer than 255 characters.';
    }

    return next;
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    setFormError('');

    const found = validate();
    setErrors(found);
    if (Object.keys(found).length > 0) return;

    setSaving(true);
    try {
      await onSave(log.id, {
        time_in: timeIn,
        time_out_am: timeOutAm || null,
        time_in_pm: timeInPm || null,
        time_out: timeOut || null,
        attendance_status: status as AttendanceStatus,
        late_minutes: Number(lateMinutes),
        undertime_minutes: Number(undertimeMinutes),
        edit_remark: remark.trim(),
      });
    } catch (err) {
      const serverErrors = getValidationErrors(err);
      const mapped: Record<string, string> = {};
      Object.entries(serverErrors).forEach(([field, messages]) => {
        if (messages[0]) mapped[field] = messages[0];
      });
      setErrors(mapped);
      setFormError(Object.keys(mapped).length > 0 ? '' : getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} noValidate>
      <div className="mb-5 rounded-xl bg-gray-50 px-4 py-3">
        <p className="font-semibold [overflow-wrap:anywhere]">{fullName(info?.user)}</p>
        <p className="text-sm text-gray-500">
          {info?.employment_id ?? '—'} · {info?.department?.department_name ?? '—'} · {formatDate(log.date)}
        </p>
      </div>

      <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
        <FormField label="Time in" error={errors.time_in}>
          <input type="time" className="input" value={timeIn} onChange={(e) => setTimeIn(e.target.value)} />
        </FormField>
        <FormField label="Time out (Break)" error={errors.time_out_am} hint="Leave empty if there is no break scan.">
          <input type="time" className="input" value={timeOutAm} onChange={(e) => setTimeOutAm(e.target.value)} />
        </FormField>
        <FormField label="Time in (Break)" error={errors.time_in_pm} hint="Back from the break. Leave empty if not scanned.">
          <input type="time" className="input" value={timeInPm} onChange={(e) => setTimeInPm(e.target.value)} />
        </FormField>
        <FormField label="Time out" error={errors.time_out} hint="Leave empty if the employee has not checked out.">
          <input type="time" className="input" value={timeOut} onChange={(e) => setTimeOut(e.target.value)} />
        </FormField>
        <FormField label="Status" error={errors.attendance_status}>
          <select className="input" value={status} onChange={(e) => setStatus(e.target.value as AttendanceStatus | '')}>
            <option value="">Select status</option>
            {statuses.map((s) => (
              <option key={s} value={s}>{attendanceStatusLabels[s]}</option>
            ))}
          </select>
        </FormField>
        <div className="hidden sm:block" />
        <FormField label="Late (minutes)" error={errors.late_minutes}>
          <input
            type="number"
            min={0}
            max={1440}
            className="input"
            value={lateMinutes}
            onChange={(e) => setLateMinutes(e.target.value)}
          />
        </FormField>
        <FormField label="Undertime (minutes)" error={errors.undertime_minutes}>
          <input
            type="number"
            min={0}
            max={1440}
            className="input"
            value={undertimeMinutes}
            onChange={(e) => setUndertimeMinutes(e.target.value)}
          />
        </FormField>
      </div>

      <FormField
        label="Remark (required)"
        error={errors.edit_remark}
        hint="Why is this log being edited? The change is recorded in the audit log."
      >
        <textarea
          className="input min-h-24 resize-y"
          maxLength={255}
          placeholder="e.g. Biometric device did not record the time out"
          value={remark}
          onChange={(e) => setRemark(e.target.value)}
        />
      </FormField>

      {log.is_edited && log.edit_remark && (
        <p className="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700 [overflow-wrap:anywhere]">
          Last edit remark: {log.edit_remark}
        </p>
      )}

      {formError && <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{formError}</p>}

      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={onClose} disabled={saving}>
          Cancel
        </Button>
        <Button type="submit" loading={saving}>
          Save changes
        </Button>
      </div>
    </form>
  );
}

interface Props {
  log: AttendanceLog | null;
  onClose: () => void;
  onSave: (id: number, payload: AttendanceUpdatePayload) => Promise<void>;
}

// HR edit for personal reasons or biometric bugs (remark required, logged)
export default function AttendanceEditModal({ log, onClose, onSave }: Props) {
  return (
    <Modal open={log !== null} title="Edit attendance" size="lg" onClose={onClose}>
      {log && <EditForm key={log.id} log={log} onClose={onClose} onSave={onSave} />}
    </Modal>
  );
}