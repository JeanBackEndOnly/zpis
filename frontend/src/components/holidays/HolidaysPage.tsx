import { CalendarPlus, Copy, Pencil, Plus, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import type { HolidayService } from '../../services/holidayService';
import type {
  Holiday,
  HolidayListData,
  HolidayPayload,
  HolidayScope,
  HolidayType,
} from '../../types/holiday';

const typeStyles: Record<HolidayType, string> = {
  regular: 'bg-red-50 text-red-700 ring-red-600/20',
  special_non_working: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  special_working: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  local: 'bg-green-50 text-green-700 ring-green-600/20',
};

const formatDate = (value: string) =>
  new Date(`${value}T00:00:00`).toLocaleDateString(undefined, {
    weekday: 'short',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });

const emptyForm = (year: number): HolidayPayload => ({
  holiday_date: `${year}-01-01`,
  name: '',
  type: 'regular',
  scope: 'all',
  department_id: null,
});

/* ------------------------------------------------------------------ */
/* Add / edit                                                          */
/* ------------------------------------------------------------------ */

function HolidayModal({
  open,
  editing,
  year,
  data,
  service,
  onClose,
  onSaved,
}: {
  open: boolean;
  editing: Holiday | null;
  year: number;
  data: HolidayListData;
  service: HolidayService;
  onClose: () => void;
  onSaved: () => void;
}) {
  const toast = useToast();
  const [form, setForm] = useState<HolidayPayload>(emptyForm(year));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!open) return;
    setErrors({});
    setForm(
      editing
        ? {
            holiday_date: editing.holiday_date,
            name: editing.name,
            type: editing.type,
            scope: editing.scope,
            department_id: editing.department_id,
          }
        : emptyForm(year),
    );
  }, [open, editing, year]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});

    try {
      const res = editing ? await service.update(editing.id, form) : await service.create(form);
      toast.success(res.message);
      onSaved();
      onClose();
    } catch (err) {
      const fieldErrors = getValidationErrors(err);
      setErrors(fieldErrors);
      if (Object.keys(fieldErrors).length === 0) toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open={open} title={editing ? 'Edit holiday' : 'Add holiday'} onClose={onClose}>
      <form onSubmit={submit}>
        <FormField label="Date" error={errors.holiday_date?.[0]}>
          <input
            type="date"
            className="input"
            value={form.holiday_date}
            onChange={(e) => setForm({ ...form, holiday_date: e.target.value })}
            required
          />
        </FormField>

        <FormField label="Name" error={errors.name?.[0]}>
          <input
            className="input"
            value={form.name}
            maxLength={100}
            onChange={(e) => setForm({ ...form, name: e.target.value })}
            required
          />
        </FormField>

        <FormField label="Type" error={errors.type?.[0]}>
          <select
            className="input"
            value={form.type}
            onChange={(e) => setForm({ ...form, type: e.target.value as HolidayType })}
          >
            {data.types.map((t) => (
              <option key={t.value} value={t.value}>{t.label}</option>
            ))}
          </select>
        </FormField>

        <FormField label="Applies to" error={errors.scope?.[0]}>
          <select
            className="input"
            value={form.scope}
            onChange={(e) =>
              setForm({
                ...form,
                scope: e.target.value as HolidayScope,
                department_id: e.target.value === 'all' ? null : form.department_id,
              })
            }
          >
            <option value="all">All departments</option>
            <option value="department">One department</option>
          </select>
        </FormField>

        {form.scope === 'department' && (
          <FormField label="Department" error={errors.department_id?.[0]}>
            <select
              className="input"
              value={form.department_id ?? ''}
              onChange={(e) => setForm({ ...form, department_id: e.target.value ? Number(e.target.value) : null })}
              required
            >
              <option value="">Choose a department</option>
              {data.departments.map((d) => (
                <option key={d.id} value={d.id}>{d.department_name}</option>
              ))}
            </select>
          </FormField>
        )}

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>{editing ? 'Save changes' : 'Add holiday'}</Button>
        </div>
      </form>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* Copy a year                                                         */
/* ------------------------------------------------------------------ */

function CopyModal({
  open,
  year,
  years,
  service,
  onClose,
  onSaved,
}: {
  open: boolean;
  year: number;
  years: number[];
  service: HolidayService;
  onClose: () => void;
  onSaved: () => void;
}) {
  const toast = useToast();
  const [fromYear, setFromYear] = useState(year - 1);
  const [toYear, setToYear] = useState(year);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!open) return;
    setFromYear(year - 1);
    setToYear(year);
    setErrors({});
  }, [open, year]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});

    try {
      const res = await service.copy({ from_year: fromYear, to_year: toYear });
      toast.success(res.message);
      onSaved();
      onClose();
    } catch (err) {
      const fieldErrors = getValidationErrors(err);
      setErrors(fieldErrors);
      if (Object.keys(fieldErrors).length === 0) toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open={open} title="Copy a year's holidays" onClose={onClose}>
      <form onSubmit={submit}>
        <div className="grid gap-x-4 sm:grid-cols-2">
          <FormField label="Copy from" error={errors.from_year?.[0]}>
            <select className="input" value={fromYear} onChange={(e) => setFromYear(Number(e.target.value))}>
              {years.map((y) => (
                <option key={y} value={y}>{y}</option>
              ))}
            </select>
          </FormField>

          <FormField label="Copy to" error={errors.to_year?.[0]}>
            <select className="input" value={toYear} onChange={(e) => setToYear(Number(e.target.value))}>
              {years.map((y) => (
                <option key={y} value={y}>{y}</option>
              ))}
            </select>
          </FormField>
        </div>

        <p className="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
          Every holiday keeps its month and day. Holidays that already exist on the new date are skipped. Holidays that
          move every year (such as Holy Week and Eid) will be on the wrong day, so edit them after copying.
        </p>

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>Copy holidays</Button>
        </div>
      </form>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

export default function HolidaysPage({ service }: { service: HolidayService }) {
  const toast = useToast();

  const [year, setYear] = useState(new Date().getFullYear());
  const [type, setType] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [data, setData] = useState<HolidayListData | null>(null);
  const [loading, setLoading] = useState(true);

  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<Holiday | null>(null);
  const [copyOpen, setCopyOpen] = useState(false);
  const [removing, setRemoving] = useState<Holiday | null>(null);
  const [removeBusy, setRemoveBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await service.list({
        year,
        type: type || undefined,
        department_id: departmentId || undefined,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [service, year, type, departmentId, toast]);

  useEffect(() => {
    setLoading(true);
    load();
  }, [load]);

  // Years to pick from: before the first load, only the one on screen
  const years = useMemo(() => data?.years ?? [year], [data, year]);

  async function confirmRemove() {
    if (!removing) return;
    setRemoveBusy(true);

    try {
      const res = await service.remove(removing.id);
      toast.success(res.message);
      setRemoving(null);
      load();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setRemoveBusy(false);
    }
  }

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Holidays</h2>
          <p className="text-sm text-gray-500">
            The holiday calendar used for holiday pay and holiday overtime. It is shared by Admin and Payroll. A date
            inside an approved payroll period can no longer change.
          </p>
        </div>

        {data && (
          <div className="flex gap-2">
            <Button variant="secondary" onClick={() => setCopyOpen(true)}>
              <Copy className="h-4 w-4" />
              Copy a year
            </Button>
            <Button
              onClick={() => {
                setEditing(null);
                setFormOpen(true);
              }}
            >
              <Plus className="h-4 w-4" />
              Add holiday
            </Button>
          </div>
        )}
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="text-xs text-gray-500">
            Year
            <select
              className="input mt-1 w-auto min-w-28"
              value={year}
              onChange={(e) => setYear(Number(e.target.value))}
            >
              {years.map((y) => (
                <option key={y} value={y}>{y}</option>
              ))}
            </select>
          </label>

          <label className="text-xs text-gray-500">
            Type
            <select className="input mt-1 w-auto min-w-44" value={type} onChange={(e) => setType(e.target.value)}>
              <option value="">All types</option>
              {data?.types.map((t) => (
                <option key={t.value} value={t.value}>{t.label}</option>
              ))}
            </select>
          </label>

          <label className="text-xs text-gray-500">
            Department
            <select
              className="input mt-1 w-auto min-w-44"
              value={departmentId}
              onChange={(e) => setDepartmentId(e.target.value)}
            >
              <option value="">All departments</option>
              {data?.departments.map((d) => (
                <option key={d.id} value={d.id}>{d.department_name}</option>
              ))}
            </select>
          </label>

          {data && (
            <span className="pb-2 text-sm text-gray-500">
              {data.holidays.length} holiday{data.holidays.length === 1 ? '' : 's'}
            </span>
          )}
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Date</th>
                <th className="px-4 py-3">Holiday</th>
                <th className="px-4 py-3">Type</th>
                <th className="px-4 py-3">Applies to</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={5} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data && data.holidays.length ? (
                data.holidays.map((h) => (
                  <tr key={h.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(h.holiday_date)}</td>
                    <td className="px-4 py-3 font-medium text-gray-900">{h.name}</td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${typeStyles[h.type]}`}
                      >
                        {h.type_label}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-gray-600">
                      {h.scope === 'all' ? 'All departments' : (h.department_name ?? 'One department')}
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-1">
                        <button
                          type="button"
                          aria-label={`Edit ${h.name}`}
                          onClick={() => {
                            setEditing(h);
                            setFormOpen(true);
                          }}
                          className="rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                        >
                          <Pencil className="h-4 w-4" />
                        </button>
                        <button
                          type="button"
                          aria-label={`Remove ${h.name}`}
                          onClick={() => setRemoving(h)}
                          className="rounded-lg p-1.5 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={5} className="px-4 py-12 text-center text-gray-400">
                    <CalendarPlus className="mx-auto mb-2 h-6 w-6" />
                    No holidays for {year}. Add one, or copy the list of another year.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {data && (
        <>
          <HolidayModal
            open={formOpen}
            editing={editing}
            year={year}
            data={data}
            service={service}
            onClose={() => setFormOpen(false)}
            onSaved={load}
          />
          <CopyModal
            open={copyOpen}
            year={year}
            years={years}
            service={service}
            onClose={() => setCopyOpen(false)}
            onSaved={load}
          />
        </>
      )}

      <Modal open={removing !== null} title="Remove holiday" onClose={() => setRemoving(null)}>
        <p className="mb-5 text-sm text-gray-600">
          Remove <span className="font-medium text-gray-900">{removing?.name}</span>
          {removing ? ` (${formatDate(removing.holiday_date)})` : ''} from the calendar? The removal is saved in the
          audit log.
        </p>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setRemoving(null)}>Cancel</Button>
          <Button variant="primary" loading={removeBusy} onClick={confirmRemove}>Remove</Button>
        </div>
      </Modal>
    </div>
  );
}