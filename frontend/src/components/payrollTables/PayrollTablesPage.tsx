import { AlertTriangle, Pencil, Plus, Power, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';
import Button from '../Button/Button';
import FormField from '../FormField/FormField';
import Modal from '../Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import type { PayrollTableService } from '../../services/payrollTableService';
import type {
  PayrollTableCoverage,
  PayrollTableData,
  PayrollTablePayload,
  PayrollTableRow,
  PayrollTableRowStatus,
} from '../../types/payrollTable';
import { formatDate, tabs, type Field, type TabConfig } from './tabs';

const statusStyles: Record<PayrollTableRowStatus, string> = {
  current: 'bg-green-50 text-green-700 ring-green-600/20',
  upcoming: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  retired: 'bg-gray-100 text-gray-600 ring-gray-500/20',
};

const statusLabels: Record<PayrollTableRowStatus, string> = {
  current: 'In force',
  upcoming: 'Upcoming',
  retired: 'Retired',
};

type FormState = Record<string, string | boolean>;

const todayString = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

/** The choices of a select field: from the server (optionsKey) or fixed on the field. */
function choicesOf(field: Field, data: PayrollTableData) {
  return field.optionsKey ? data.options[field.optionsKey] : (field.options ?? []);
}

/** The values a form starts with: the row when editing, otherwise the defaults of each field. */
function initialForm(tab: TabConfig, data: PayrollTableData, row: PayrollTableRow | null): FormState {
  const form: FormState = {};

  for (const field of tab.fields) {
    if (row) {
      const value = row[field.name];
      form[field.name] = field.type === 'checkbox' ? Boolean(value) : value === null || value === undefined ? '' : String(value);
    } else if (field.type === 'checkbox') {
      form[field.name] = Boolean(field.defaultValue);
    } else if (field.type === 'select') {
      form[field.name] = String(field.defaultValue ?? choicesOf(field, data)[0]?.value ?? '');
    } else {
      form[field.name] = String(field.defaultValue ?? '');
    }
  }

  return form;
}

/** The form -> the body of the request (an empty field is sent as nothing). */
function toPayload(tab: TabConfig, form: FormState): PayrollTablePayload {
  const payload: PayrollTablePayload = { ...(tab.fixed ?? {}) };

  for (const field of tab.fields) {
    const value = form[field.name];
    payload[field.name] = field.type === 'checkbox' ? Boolean(value) : value === '' ? null : String(value);
  }

  return payload;
}

/* ------------------------------------------------------------------ */
/* Add / edit a row                                                    */
/* ------------------------------------------------------------------ */

function RowModal({
  open,
  tab,
  data,
  editing,
  service,
  onClose,
  onSaved,
}: {
  open: boolean;
  tab: TabConfig;
  data: PayrollTableData;
  editing: PayrollTableRow | null;
  service: PayrollTableService;
  onClose: () => void;
  onSaved: () => void;
}) {
  const toast = useToast();
  const [form, setForm] = useState<FormState>({});
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!open) return;
    setErrors({});
    setForm(initialForm(tab, data, editing));
    // The form is rebuilt only when it opens, not each time the list reloads
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, tab, editing]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});

    try {
      const payload = toPayload(tab, form);
      const res = editing
        ? await service.update(tab.table, editing.id, payload)
        : await service.create(tab.table, payload);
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
    <Modal open={open} title={`${editing ? 'Edit' : 'Add'} row: ${tab.label}`} onClose={onClose} size="lg">
      <form onSubmit={submit}>
        {errors.form?.[0] && (
          <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errors.form[0]}</p>
        )}

        <div className="grid gap-x-4 sm:grid-cols-2">
          {tab.fields.map((field) => {
            if (field.type === 'checkbox') {
              return (
                <label key={field.name} className="mb-4 flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                  <input
                    type="checkbox"
                    className="h-4 w-4 rounded border-gray-300"
                    checked={Boolean(form[field.name])}
                    onChange={(e) => setForm({ ...form, [field.name]: e.target.checked })}
                  />
                  {field.label}
                </label>
              );
            }

            return (
              <FormField key={field.name} label={field.label} error={errors[field.name]?.[0]} hint={field.hint}>
                {field.type === 'select' ? (
                  <select
                    className="input"
                    value={String(form[field.name] ?? '')}
                    onChange={(e) => setForm({ ...form, [field.name]: e.target.value })}
                    required={field.required}
                  >
                    {choicesOf(field, data).map((o) => (
                      <option key={o.value} value={o.value}>{o.label}</option>
                    ))}
                  </select>
                ) : (
                  <input
                    className="input"
                    type={field.type}
                    step={field.step}
                    min={field.type === 'number' ? 0 : undefined}
                    value={String(form[field.name] ?? '')}
                    onChange={(e) => setForm({ ...form, [field.name]: e.target.value })}
                    required={field.required}
                  />
                )}
              </FormField>
            );
          })}
        </div>

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>{editing ? 'Save changes' : 'Add row'}</Button>
        </div>
      </form>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* Retire a row                                                        */
/* ------------------------------------------------------------------ */

function RetireModal({
  row,
  tab,
  service,
  onClose,
  onSaved,
}: {
  row: PayrollTableRow | null;
  tab: TabConfig;
  service: PayrollTableService;
  onClose: () => void;
  onSaved: () => void;
}) {
  const toast = useToast();
  const [date, setDate] = useState(todayString());
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!row) return;
    setDate(todayString());
    setError('');
  }, [row]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!row) return;

    setSaving(true);
    setError('');

    try {
      const res = await service.retire(tab.table, row.id, date);
      toast.success(res.message);
      onSaved();
      onClose();
    } catch (err) {
      const fieldErrors = getValidationErrors(err);
      const first = Object.values(fieldErrors)[0]?.[0];
      if (first) setError(first);
      else toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  return (
    <Modal open={row !== null} title="Retire row" onClose={onClose}>
      <form onSubmit={submit}>
        <p className="mb-4 text-sm text-gray-600">
          A retired row stays in the table for history but is not used after its last day. To change an amount, retire
          the old row and add a new row that starts the next day.
        </p>

        <FormField label="Last day this row is valid" error={error}>
          <input type="date" className="input" value={date} onChange={(e) => setDate(e.target.value)} required />
        </FormField>

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>Retire row</Button>
        </div>
      </form>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

export default function PayrollTablesPage({
  service,
  readOnly,
}: {
  service: PayrollTableService;
  readOnly: boolean;
}) {
  const toast = useToast();

  const [tabKey, setTabKey] = useState(tabs[0].key);
  const [status, setStatus] = useState<'active' | 'retired' | 'all'>('active');
  const [periodType, setPeriodType] = useState('');
  const [data, setData] = useState<PayrollTableData | null>(null);
  const [loading, setLoading] = useState(true);
  const [coverage, setCoverage] = useState<PayrollTableCoverage | null>(null);

  const [formOpen, setFormOpen] = useState(false);
  const [editing, setEditing] = useState<PayrollTableRow | null>(null);
  const [retiring, setRetiring] = useState<PayrollTableRow | null>(null);
  const [removing, setRemoving] = useState<PayrollTableRow | null>(null);
  const [removeBusy, setRemoveBusy] = useState(false);

  const tab = useMemo(() => tabs.find((t) => t.key === tabKey) ?? tabs[0], [tabKey]);

  const load = useCallback(async () => {
    try {
      const res = await service.list(tab.table, {
        status,
        agency: tab.fixed?.agency,
        period_type: tab.filterPeriodType ? periodType || undefined : undefined,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [service, tab, status, periodType, toast]);

  const loadCoverage = useCallback(async () => {
    try {
      const res = await service.coverage();
      setCoverage(res.data);
    } catch {
      // The reminder is a help: the page works without it
      setCoverage(null);
    }
  }, [service]);

  useEffect(() => {
    setLoading(true);
    load();
  }, [load]);

  useEffect(() => {
    loadCoverage();
  }, [loadCoverage]);

  // After a change: reload the rows and the reminders (a new row can clear a warning)
  const reload = useCallback(() => {
    load();
    loadCoverage();
  }, [load, loadCoverage]);

  async function confirmRemove() {
    if (!removing) return;
    setRemoveBusy(true);

    try {
      const res = await service.remove(tab.table, removing.id);
      toast.success(res.message);
      setRemoving(null);
      reload();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setRemoveBusy(false);
    }
  }

  const columnCount = tab.columns.length + 2;

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">
            {readOnly ? 'Rate and Contribution Tables' : 'Payroll Tables'}
          </h2>
          <p className="text-sm text-gray-500">
            The tables the payroll computation looks up. Every row has an effective date.
            {readOnly
              ? ' You can look at them; Admin maintains them.'
              : ' A row used by an approved payroll period can only be retired, so an approved period never changes.'}
          </p>
        </div>

        {!readOnly && data && (
          <Button
            onClick={() => {
              setEditing(null);
              setFormOpen(true);
            }}
          >
            <Plus className="h-4 w-4" />
            Add row
          </Button>
        )}
      </div>

      {coverage && coverage.warnings.length > 0 && (
        <div className="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
          <p className="mb-2 flex items-center gap-2 font-semibold">
            <AlertTriangle className="h-4 w-4" />
            Missing for the coming period{coverage.period ? ` (${coverage.period})` : ''}
          </p>
          <ul className="list-disc space-y-1 pl-6">
            {coverage.warnings.map((w) => (
              <li key={w.message}>{w.message}</li>
            ))}
          </ul>
        </div>
      )}

      <div className="mb-4 flex flex-wrap gap-1 rounded-2xl border border-gray-200 bg-white p-1.5 shadow-sm">
        {tabs.map((t) => (
          <button
            key={t.key}
            type="button"
            onClick={() => {
              setTabKey(t.key);
              setPeriodType('');
            }}
            className={`rounded-xl px-3 py-1.5 text-sm font-medium transition ${
              t.key === tabKey ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100'
            }`}
          >
            {t.label}
          </button>
        ))}
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="border-b border-gray-100 p-4">
          <p className="mb-3 text-sm text-gray-500">{tab.blurb}</p>

          <div className="flex flex-wrap items-end gap-3">
            <label className="text-xs text-gray-500">
              Show
              <select
                className="input mt-1 w-auto min-w-36"
                value={status}
                onChange={(e) => setStatus(e.target.value as 'active' | 'retired' | 'all')}
              >
                <option value="active">In force and upcoming</option>
                <option value="retired">Retired</option>
                <option value="all">All rows</option>
              </select>
            </label>

            {tab.filterPeriodType && data && (
              <label className="text-xs text-gray-500">
                Period type
                <select
                  className="input mt-1 w-auto min-w-36"
                  value={periodType}
                  onChange={(e) => setPeriodType(e.target.value)}
                >
                  <option value="">All</option>
                  {data.options.period_types.map((o) => (
                    <option key={o.value} value={o.value}>{o.label}</option>
                  ))}
                </select>
              </label>
            )}

            {data?.locked_until && (
              <span className="pb-2 text-xs text-gray-400">
                Locked up to {formatDate(data.locked_until)} (last approved payroll period)
              </span>
            )}
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                {tab.columns.map((c) => (
                  <th key={c.header} className="px-4 py-3">{c.header}</th>
                ))}
                <th className="px-4 py-3">Status</th>
                {!readOnly && <th className="px-4 py-3 text-right">Actions</th>}
              </tr>
            </thead>
            <tbody>
              {loading || !data ? (
                <tr><td colSpan={columnCount} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data.rows.length ? (
                data.rows.map((row) => (
                  <tr key={row.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    {tab.columns.map((c) => (
                      <td key={c.header} className="px-4 py-3 text-gray-600">{c.render(row, data.options)}</td>
                    ))}
                    <td className="whitespace-nowrap px-4 py-3">
                      <span
                        className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusStyles[row.status]}`}
                      >
                        {statusLabels[row.status]}
                      </span>
                      {row.frozen && (
                        <span className="ml-2 text-xs text-gray-400" title="Used by an approved payroll period">
                          Locked
                        </span>
                      )}
                    </td>
                    {!readOnly && (
                      <td className="px-4 py-3">
                        <div className="flex justify-end gap-1">
                          {!row.frozen && (
                            <button
                              type="button"
                              aria-label="Edit row"
                              onClick={() => {
                                setEditing(row);
                                setFormOpen(true);
                              }}
                              className="rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                            >
                              <Pencil className="h-4 w-4" />
                            </button>
                          )}
                          {row.status !== 'retired' && row.status !== 'upcoming' && (
                            <button
                              type="button"
                              aria-label="Retire row"
                              title="Retire (give it an end date)"
                              onClick={() => setRetiring(row)}
                              className="rounded-lg p-1.5 text-gray-400 transition hover:bg-amber-50 hover:text-amber-600"
                            >
                              <Power className="h-4 w-4" />
                            </button>
                          )}
                          {row.status === 'upcoming' && !row.frozen && (
                            <button
                              type="button"
                              aria-label="Remove row"
                              title="Remove (it has not started yet)"
                              onClick={() => setRemoving(row)}
                              className="rounded-lg p-1.5 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                            >
                              <Trash2 className="h-4 w-4" />
                            </button>
                          )}
                        </div>
                      </td>
                    )}
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={columnCount} className="px-4 py-12 text-center text-gray-400">
                    Nothing here yet.{!readOnly ? ' Add the first row.' : ''}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {!readOnly && data && (
        <>
          <RowModal
            open={formOpen}
            tab={tab}
            data={data}
            editing={editing}
            service={service}
            onClose={() => setFormOpen(false)}
            onSaved={reload}
          />
          <RetireModal row={retiring} tab={tab} service={service} onClose={() => setRetiring(null)} onSaved={reload} />

          <Modal open={removing !== null} title="Remove row" onClose={() => setRemoving(null)}>
            <p className="mb-5 text-sm text-gray-600">
              Remove this row? It has not started yet, so nothing was computed with it. The removal is saved in the
              audit log.
            </p>
            <div className="flex justify-end gap-2">
              <Button variant="secondary" onClick={() => setRemoving(null)}>Cancel</Button>
              <Button variant="primary" loading={removeBusy} onClick={confirmRemove}>Remove</Button>
            </div>
          </Modal>
        </>
      )}
    </div>
  );
}