import { CalendarClock, ChevronLeft, ChevronRight, Pencil, Plus, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { scheduleRequestService, type ScheduleRequestService } from '../../services/head/scheduleRequestService';
import type { ScheduleBatchStatus } from '../../types/admin/scheduleBatch';
import type { HeadScheduleRequest, HeadScope } from '../../types/head/schedule';
import ScheduleRequestEditor from './ScheduleRequestEditor';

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

const filters: { value: '' | ScheduleBatchStatus; label: string }[] = [
  { value: '', label: 'All' },
  { value: 'draft', label: 'Draft' },
  { value: 'submitted', label: 'Submitted' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
];

const input =
  'w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-900 focus:border-red-500 focus:outline-none focus:ring-4 focus:ring-red-500/10';

const target = (batch: HeadScheduleRequest) =>
  [batch.department?.department_name, batch.unit_section?.unit_section_name].filter(Boolean).join(' · ') || '—';

function StatusPill({ status }: { status: ScheduleBatchStatus }) {
  return (
    <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusStyles[status]}`}>
      {statusLabels[status]}
    </span>
  );
}

/* ------------------------------------------------------------------ */
/* New request modal                                                   */
/* ------------------------------------------------------------------ */

interface TargetOption {
  key: string;
  label: string;
  department_id: number;
  unit_section_id: number | null;
}

function buildTargets(scope: HeadScope): TargetOption[] {
  const departmentName = new Map(scope.departments.map((d) => [d.id, d.department_name]));
  const list: TargetOption[] = scope.departments.map((d) => ({
    key: `d${d.id}`,
    label: `${d.department_name} (whole department)`,
    department_id: d.id,
    unit_section_id: null,
  }));

  scope.units.forEach((u) =>
    list.push({
      key: `u${u.id}`,
      label: `${departmentName.get(u.department_id) ?? 'Department'} · ${u.unit_section_name}`,
      department_id: u.department_id,
      unit_section_id: u.id,
    }),
  );

  return list;
}

function NewRequestModal({
  open,
  targets,
  service,
  onClose,
  onCreated,
}: {
  open: boolean;
  targets: TargetOption[];
  service: ScheduleRequestService;
  onClose: () => void;
  onCreated: (batch: HeadScheduleRequest) => void;
}) {
  const [targetKey, setTargetKey] = useState('');
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (open) {
      setTargetKey(targets[0]?.key ?? '');
      setStart('');
      setEnd('');
      setError('');
    }
  }, [open, targets]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    const chosen = targets.find((t) => t.key === targetKey);

    if (!chosen) return setError('Please select a department or unit section.');
    if (!start || !end) return setError('Please select the start and end dates.');
    if (end < start) return setError('The end date must be on or after the start date.');

    setError('');
    setSaving(true);
    try {
      const res = await service.create({
        department_id: chosen.department_id,
        unit_section_id: chosen.unit_section_id,
        period_start: start,
        period_end: end,
      });
      onCreated(res.data);
    } catch (err) {
      const validation = getValidationErrors(err);
      setError(Object.values(validation)[0]?.[0] ?? getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open={open} title="New schedule request" onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}

        <label className="block text-sm">
          <span className="mb-1 block font-medium text-gray-700">Department / unit section</span>
          <select className={input} value={targetKey} onChange={(e) => setTargetKey(e.target.value)}>
            {targets.map((t) => (
              <option key={t.key} value={t.key}>{t.label}</option>
            ))}
          </select>
        </label>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-gray-700">Period start</span>
            <input type="date" className={input} value={start} onChange={(e) => setStart(e.target.value)} />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-gray-700">Period end</span>
            <input type="date" className={input} value={end} min={start || undefined} onChange={(e) => setEnd(e.target.value)} />
          </label>
        </div>

        <p className="text-xs text-gray-500">
          The request is saved as a draft. You then assign a shift to each employee per day (up to 62 days), and submit it to HR.
        </p>

        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>Create draft</Button>
        </div>
      </form>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

interface Props {
  service?: ScheduleRequestService; // head API (default), admin API or payroll API
  audience?: 'head' | 'admin' | 'payroll';
}

// Head / Admin / Payroll > Scheduling > Schedule Requests.
// Whoever heads a department or unit section never assigns schedules directly:
// they file a request and HR approves or rejects it.
export default function ScheduleRequests({ service = scheduleRequestService, audience = 'head' }: Props) {
  const toast = useToast();
  const [rows, setRows] = useState<HeadScheduleRequest[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [status, setStatus] = useState<'' | ScheduleBatchStatus>('');
  const [loading, setLoading] = useState(true);
  const [targets, setTargets] = useState<TargetOption[]>([]);
  const [showNew, setShowNew] = useState(false);
  const [openId, setOpenId] = useState<number | null>(null);
  const [discarding, setDiscarding] = useState<HeadScheduleRequest | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await service.list({ page, status: status || undefined });
      setRows(res.data.data);
      setLastPage(res.data.last_page);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [service, page, status, toast]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    service
      .options()
      .then((res) => setTargets(buildTargets(res.data.scope)))
      .catch((err) => toast.error(getErrorMessage(err)));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  async function discard() {
    if (!discarding) return;
    setBusy(true);
    try {
      const res = await service.discard(discarding.id);
      toast.success(res.message);
      setDiscarding(null);
      load();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(false);
    }
  }

  if (openId !== null) {
    return (
      <ScheduleRequestEditor
        service={service}
        batchId={openId}
        onBack={() => {
          setOpenId(null);
          load();
        }}
      />
    );
  }

  return (
    <div>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-semibold text-gray-900">
            <CalendarClock className="h-6 w-6 text-red-600" /> Schedule Requests
          </h1>
          <p className="mt-1 max-w-2xl text-sm text-gray-500">
            Create the schedule of the department or unit you head and submit it to HR. Only Approved schedules are official.
            If HR rejects a request, edit it and resubmit.
          </p>
        </div>
        <Button onClick={() => setShowNew(true)} disabled={!targets.length}>
          <Plus className="h-4 w-4" /> New request
        </Button>
      </div>

      {!targets.length && (
        <p className="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
          {audience === 'admin'
            ? 'You are not assigned as the head of a department or unit section yet, so you cannot create schedule requests. Assign your employee record as the head under System Management (Department or Unit Section) first.'
            : 'You are not assigned as the head of a department or unit section yet, so you cannot create schedule requests. Please contact HR or an administrator.'}
        </p>
      )}

      <div className="mt-5 flex flex-wrap gap-2">
        {filters.map((f) => (
          <button
            key={f.value}
            onClick={() => {
              setStatus(f.value);
              setPage(1);
            }}
            className={`rounded-full px-3 py-1 text-sm transition ${
              status === f.value ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
            }`}
          >
            {f.label}
          </button>
        ))}
      </div>

      <div className="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table className="w-full text-left text-sm">
          <thead className="bg-gray-50 text-xs font-medium text-gray-500">
            <tr>
              <th className="px-4 py-3">Department / unit</th>
              <th className="px-4 py-3">Period</th>
              <th className="px-4 py-3">Shifts</th>
              <th className="px-4 py-3">Status</th>
              <th className="px-4 py-3">HR remark</th>
              <th className="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            {loading ? (
              <tr><td colSpan={6} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
            ) : rows.length ? (
              rows.map((row) => (
                <tr key={row.id} className="border-t border-gray-100">
                  <td className="px-4 py-3 font-medium text-gray-900">{target(row)}</td>
                  <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                    {formatDate(row.period_start)} – {formatDate(row.period_end)}
                  </td>
                  <td className="px-4 py-3 text-gray-600">{row.employee_schedules_count ?? 0}</td>
                  <td className="px-4 py-3"><StatusPill status={row.status} /></td>
                  <td className="max-w-xs px-4 py-3 text-gray-600">
                    {row.status === 'rejected' && row.review_remark ? row.review_remark : '—'}
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex justify-end gap-2">
                      <Button variant="secondary" className="px-3 py-1.5" onClick={() => setOpenId(row.id)}>
                        <Pencil className="h-4 w-4" /> {row.can_edit ? (row.status === 'rejected' ? 'Edit & resubmit' : 'Edit') : 'View'}
                      </Button>
                      {row.can_discard && (
                        <Button variant="danger" className="px-3 py-1.5" onClick={() => setDiscarding(row)} aria-label="Discard draft">
                          <Trash2 className="h-4 w-4" />
                        </Button>
                      )}
                    </div>
                  </td>
                </tr>
              ))
            ) : (
              <tr><td colSpan={6} className="px-4 py-10 text-center text-gray-400">No schedule requests yet.</td></tr>
            )}
          </tbody>
        </table>
      </div>

      {lastPage > 1 && (
        <div className="mt-4 flex items-center justify-end gap-2 text-sm text-gray-600">
          <Button variant="secondary" className="px-2 py-1.5" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            <ChevronLeft className="h-4 w-4" />
          </Button>
          <span>Page {page} of {lastPage}</span>
          <Button variant="secondary" className="px-2 py-1.5" disabled={page >= lastPage} onClick={() => setPage((p) => p + 1)}>
            <ChevronRight className="h-4 w-4" />
          </Button>
        </div>
      )}

      <NewRequestModal
        open={showNew}
        targets={targets}
        service={service}
        onClose={() => setShowNew(false)}
        onCreated={(batch) => {
          setShowNew(false);
          toast.success('Draft created. Now assign the shifts.');
          setOpenId(batch.id);
        }}
      />

      <Modal open={!!discarding} title="Discard draft" onClose={() => setDiscarding(null)}>
        <p className="text-sm text-gray-600">
          Discard the draft for <strong>{discarding ? target(discarding) : ''}</strong>? All shifts you entered in it will be removed.
        </p>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setDiscarding(null)}>Keep</Button>
          <Button loading={busy} onClick={discard}>Discard</Button>
        </div>
      </Modal>
    </div>
  );
}