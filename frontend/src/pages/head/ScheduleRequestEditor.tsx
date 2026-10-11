import { ArrowLeft, Save, Send } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { scheduleRequestService, type ScheduleRequestService } from '../../services/head/scheduleRequestService';
import type { ScheduleBatchStatus } from '../../types/admin/scheduleBatch';
import type { EntryChange, ScheduleRequestDetail } from '../../types/head/schedule';

const statusStyles: Record<ScheduleBatchStatus, string> = {
  draft: 'bg-gray-100 text-gray-600 ring-gray-500/20',
  submitted: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  approved: 'bg-green-50 text-green-700 ring-green-600/20',
  rejected: 'bg-red-50 text-red-700 ring-red-600/20',
};

const statusLabels: Record<ScheduleBatchStatus, string> = {
  draft: 'Draft',
  submitted: 'Submitted',
  approved: 'Approved',
  rejected: 'Rejected',
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

const input =
  'w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-900 focus:border-red-500 focus:outline-none focus:ring-4 focus:ring-red-500/10';

const key = (employeeId: number, date: string) => `${employeeId}|${date}`;

// Every date from start to end (inclusive), as YYYY-MM-DD
function datesBetween(start: string, end: string): string[] {
  const list: string[] = [];
  const cursor = new Date(`${start}T00:00:00`);
  const last = new Date(`${end}T00:00:00`);

  while (cursor <= last && list.length < 400) {
    const m = String(cursor.getMonth() + 1).padStart(2, '0');
    const d = String(cursor.getDate()).padStart(2, '0');
    list.push(`${cursor.getFullYear()}-${m}-${d}`);
    cursor.setDate(cursor.getDate() + 1);
  }

  return list;
}

interface EditorProps {
  batchId: number;
  onBack: () => void;
  service?: ScheduleRequestService; // head API (default) or admin API
}

// Head / Admin > Scheduling > Schedule Requests: the shift grid of one request (employees x days)
export default function ScheduleRequestEditor({ batchId, onBack, service = scheduleRequestService }: EditorProps) {
  const toast = useToast();
  const [detail, setDetail] = useState<ScheduleRequestDetail | null>(null);
  const [loadError, setLoadError] = useState('');
  const [edits, setEdits] = useState<Record<string, number | null>>({});
  const [saving, setSaving] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [confirmSubmit, setConfirmSubmit] = useState(false);
  const [error, setError] = useState('');
  const [periodStart, setPeriodStart] = useState('');
  const [periodEnd, setPeriodEnd] = useState('');
  const [savingPeriod, setSavingPeriod] = useState(false);

  const apply = useCallback((data: ScheduleRequestDetail) => {
    setDetail(data);
    setEdits({});
    setPeriodStart(data.batch.period_start);
    setPeriodEnd(data.batch.period_end);
  }, []);

  useEffect(() => {
    let cancelled = false;
    service
      .get(batchId)
      .then((res) => !cancelled && apply(res.data))
      .catch((err) => !cancelled && setLoadError(getErrorMessage(err)));
    return () => {
      cancelled = true;
    };
  }, [batchId, apply, service]);

  // Saved shifts: employee|date -> template id
  const saved = useMemo(() => {
    const map: Record<string, number> = {};
    detail?.entries.forEach((e) => {
      map[key(e.employee_id, e.schedule_date)] = e.schedule_id;
    });
    return map;
  }, [detail]);

  const dates = useMemo(
    () => (detail ? datesBetween(detail.batch.period_start, detail.batch.period_end) : []),
    [detail],
  );

  const valueOf = (employeeId: number, date: string): number | null => {
    const k = key(employeeId, date);
    return k in edits ? edits[k] : saved[k] ?? null;
  };

  // Only the cells that differ from what is saved
  const changes: EntryChange[] = useMemo(
    () =>
      Object.entries(edits)
        .filter(([k, v]) => (saved[k] ?? null) !== v)
        .map(([k, v]) => {
          const [employee, date] = k.split('|');
          return { employee_id: Number(employee), schedule_date: date, schedule_id: v };
        }),
    [edits, saved],
  );

  function setCell(employeeId: number, date: string, value: number | null) {
    setEdits((prev) => ({ ...prev, [key(employeeId, date)]: value }));
  }

  function fillRow(employeeId: number, value: number | null) {
    setEdits((prev) => {
      const next = { ...prev };
      dates.forEach((d) => {
        next[key(employeeId, d)] = value;
      });
      return next;
    });
  }

  async function persist(): Promise<ScheduleRequestDetail | null> {
    if (!changes.length) return detail;
    const res = await service.saveEntries(batchId, changes);
    apply(res.data);
    return res.data;
  }

  async function save() {
    setError('');
    setSaving(true);
    try {
      await persist();
      toast.success('Your schedule has been saved.');
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  async function submit() {
    setError('');
    setSubmitting(true);
    try {
      await persist();
      const res = await service.submit(batchId);
      apply(res.data);
      setConfirmSubmit(false);
      toast.success(res.message);
    } catch (err) {
      setConfirmSubmit(false);
      setError(getErrorMessage(err));
    } finally {
      setSubmitting(false);
    }
  }

  async function savePeriod() {
    setError('');
    if (!periodStart || !periodEnd) return setError('Please select the start and end dates.');
    if (changes.length) return setError('Save your shifts first, then change the period.');

    setSavingPeriod(true);
    try {
      const res = await service.updatePeriod(batchId, {
        period_start: periodStart,
        period_end: periodEnd,
      });
      apply(res.data);
      toast.success(res.message);
    } catch (err) {
      const validation = getValidationErrors(err);
      setError(Object.values(validation)[0]?.[0] ?? getErrorMessage(err));
    } finally {
      setSavingPeriod(false);
    }
  }

  if (loadError) {
    return (
      <div>
        <Button variant="secondary" onClick={onBack}><ArrowLeft className="h-4 w-4" /> Back</Button>
        <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{loadError}</p>
      </div>
    );
  }

  if (!detail) return <p className="py-16 text-center text-gray-400">Loading...</p>;

  const { batch, employees, templates } = detail;
  const editable = batch.can_edit;
  const filled = employees.reduce(
    (sum, e) => sum + dates.filter((d) => valueOf(e.id, d) !== null).length,
    0,
  );
  const periodChanged = periodStart !== batch.period_start || periodEnd !== batch.period_end;

  return (
    <div>
      <Button variant="secondary" onClick={onBack}><ArrowLeft className="h-4 w-4" /> Back to requests</Button>

      <div className="mt-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-gray-900">
            {[batch.department?.department_name, batch.unit_section?.unit_section_name].filter(Boolean).join(' · ')}
          </h1>
          <p className="mt-1 text-sm text-gray-500">
            {formatDate(batch.period_start)} – {formatDate(batch.period_end)} · {employees.length} employee
            {employees.length === 1 ? '' : 's'} · {filled} shift{filled === 1 ? '' : 's'}
          </p>
        </div>
        <span className={`inline-flex items-center rounded-full px-3 py-1 text-xs font-medium ring-1 ring-inset ${statusStyles[batch.status]}`}>
          {statusLabels[batch.status]}
        </span>
      </div>

      {batch.status === 'rejected' && (
        <div className="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
          <p className="font-medium">HR rejected this request{batch.reviewer ? ` (${batch.reviewer.full_name})` : ''}.</p>
          <p className="mt-0.5">Remark: {batch.review_remark || '—'}</p>
          <p className="mt-1 text-xs text-red-700">Fix what HR asked for, then resubmit.</p>
        </div>
      )}
      {batch.status === 'submitted' && (
        <p className="mt-4 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-800">
          Waiting for HR to review. You cannot edit a submitted request.
        </p>
      )}
      {batch.status === 'approved' && (
        <p className="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">
          Approved by HR{batch.reviewer ? ` (${batch.reviewer.full_name})` : ''}. This schedule is official.
        </p>
      )}
      {error && <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}

      {editable && (
        <div className="mt-5 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4">
          <label className="text-sm">
            <span className="mb-1 block font-medium text-gray-700">Period start</span>
            <input type="date" className={input} value={periodStart} onChange={(e) => setPeriodStart(e.target.value)} />
          </label>
          <label className="text-sm">
            <span className="mb-1 block font-medium text-gray-700">Period end</span>
            <input type="date" className={input} value={periodEnd} min={periodStart || undefined} onChange={(e) => setPeriodEnd(e.target.value)} />
          </label>
          <Button variant="secondary" loading={savingPeriod} disabled={!periodChanged} onClick={savePeriod}>
            Change period
          </Button>
        </div>
      )}

      <div className="mt-5 overflow-auto rounded-xl border border-gray-200 bg-white" style={{ maxHeight: '65vh' }}>
        <table className="border-collapse text-left text-sm">
          <thead className="sticky top-0 z-20 bg-gray-50 text-xs font-medium text-gray-500">
            <tr>
              <th className="sticky left-0 z-30 min-w-56 bg-gray-50 px-3 py-2">Employee</th>
              {dates.map((d) => {
                const day = new Date(`${d}T00:00:00`);
                const weekend = day.getDay() === 0 || day.getDay() === 6;
                return (
                  <th key={d} className={`min-w-32 px-2 py-2 text-center ${weekend ? 'text-red-500' : ''}`}>
                    <div>{WEEKDAYS[day.getDay()]}</div>
                    <div className="font-semibold">{day.getMonth() + 1}/{day.getDate()}</div>
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>
            {employees.length ? (
              employees.map((emp) => (
                <tr key={emp.id} className="border-t border-gray-100">
                  <td className="sticky left-0 z-10 bg-white px-3 py-2">
                    <p className="font-medium text-gray-900">{emp.name}</p>
                    <p className="text-xs text-gray-500">{emp.employment_id}</p>
                    {editable && (
                      <select
                        className="mt-1 w-full rounded border border-gray-200 bg-white px-1 py-0.5 text-xs text-gray-600"
                        value=""
                        onChange={(e) => {
                          if (e.target.value === '') return;
                          fillRow(emp.id, e.target.value === 'off' ? null : Number(e.target.value));
                        }}
                        aria-label={`Fill every day for ${emp.name}`}
                      >
                        <option value="">Fill all days...</option>
                        <option value="off">OFF</option>
                        {templates.map((t) => (
                          <option key={t.id} value={t.id}>{t.schedule_name}</option>
                        ))}
                      </select>
                    )}
                  </td>
                  {dates.map((d) => {
                    const value = valueOf(emp.id, d);
                    const template = templates.find((t) => t.id === value);
                    const dirty = key(emp.id, d) in edits && (saved[key(emp.id, d)] ?? null) !== value;
                    return (
                      <td key={d} className={`px-1 py-1 ${dirty ? 'bg-amber-50' : ''}`}>
                        {editable ? (
                          <select
                            className="w-full rounded border border-gray-200 bg-white px-1 py-1 text-xs text-gray-800"
                            value={value ?? ''}
                            onChange={(e) => setCell(emp.id, d, e.target.value === '' ? null : Number(e.target.value))}
                          >
                            <option value="">OFF</option>
                            {templates.map((t) => (
                              <option key={t.id} value={t.id}>{t.schedule_name}</option>
                            ))}
                          </select>
                        ) : (
                          <div className="px-1 text-center text-xs text-gray-700">
                            {template ? template.schedule_name : <span className="text-gray-400">OFF</span>}
                          </div>
                        )}
                      </td>
                    );
                  })}
                </tr>
              ))
            ) : (
              <tr>
                <td className="px-4 py-10 text-center text-gray-400" colSpan={dates.length + 1}>
                  No active employees in this department or unit section.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {templates.length > 0 && (
        <p className="mt-3 text-xs text-gray-500">
          Shifts: {templates.map((t) => `${t.schedule_name} (${t.schedule_from}–${t.schedule_to})`).join(' · ')}
        </p>
      )}

      {editable && (
        <div className="mt-5 flex flex-wrap items-center justify-end gap-3">
          {changes.length > 0 && <span className="text-sm text-amber-700">{changes.length} unsaved change{changes.length === 1 ? '' : 's'}</span>}
          <Button variant="secondary" loading={saving} disabled={!changes.length} onClick={save}>
            <Save className="h-4 w-4" /> Save
          </Button>
          <Button onClick={() => setConfirmSubmit(true)} disabled={filled === 0}>
            <Send className="h-4 w-4" /> {batch.status === 'rejected' ? 'Resubmit to HR' : 'Submit to HR'}
          </Button>
        </div>
      )}

      <Modal open={confirmSubmit} title="Submit to HR" onClose={() => setConfirmSubmit(false)}>
        <p className="text-sm text-gray-600">
          Submit this schedule for HR review? You cannot edit it while it is submitted, and it is only official once HR approves it.
          {changes.length > 0 && ' Your unsaved changes will be saved first.'}
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setConfirmSubmit(false)}>Cancel</Button>
          <Button loading={submitting} onClick={submit}>Submit</Button>
        </div>
      </Modal>
    </div>
  );
}