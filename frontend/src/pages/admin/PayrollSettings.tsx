import { ArrowDown, ArrowUp, History, Pencil } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import Button from '../../components/Button/Button';
import FormField from '../../components/FormField/FormField';
import Modal from '../../components/Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { payrollSettingService } from '../../services/admin/payrollSettingService';
import type {
  PayrollSetting,
  PayrollSettingHistoryRow,
  PayrollSettingValue,
} from '../../types/admin/payrollSetting';

const GROUP_ORDER = ['Pay schedule', 'Pay rates', 'Attendance', 'Contributions and deductions'];

const formatDate = (value: string | null) =>
  value
    ? new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })
    : '—';

const formatDateTime = (value: string | null) => (value ? new Date(value).toLocaleString() : '—');

/** The value as a person reads it, for example "Semi-monthly (twice a month)" or "8.00 hours". */
function displayValue(setting: Pick<PayrollSetting, 'type' | 'options' | 'unit'>, value: PayrollSettingValue): string {
  const label = (code: string) => setting.options.find((o) => o.value === code)?.label ?? code;

  if (setting.type === 'list') {
    return (value as string[]).map((code, i) => `${i + 1}. ${label(code)}`).join('  ·  ');
  }

  if (setting.type === 'enum') return label(String(value));

  return setting.unit ? `${value} ${setting.unit}` : String(value);
}

const todayString = () => {
  const d = new Date();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${d.getFullYear()}-${month}-${day}`;
};

/* ------------------------------------------------------------------ */
/* Change a setting                                                    */
/* ------------------------------------------------------------------ */

function ChangeModal({
  setting,
  onClose,
  onSaved,
}: {
  setting: PayrollSetting | null;
  onClose: () => void;
  onSaved: () => void;
}) {
  const toast = useToast();

  const [value, setValue] = useState<PayrollSettingValue>('');
  const [effectiveFrom, setEffectiveFrom] = useState('');
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  // Start from the value in force today every time the modal opens
  useEffect(() => {
    if (!setting) return;
    setValue(setting.type === 'list' ? [...(setting.value as string[])] : String(setting.value));
    setEffectiveFrom(todayString());
    setReason('');
    setErrors({});
  }, [setting]);

  if (!setting) return null;

  const order = setting.type === 'list' ? (value as string[]) : [];

  function move(index: number, direction: -1 | 1) {
    const next = [...order];
    const target = index + direction;
    if (target < 0 || target >= next.length) return;
    [next[index], next[target]] = [next[target], next[index]];
    setValue(next);
  }

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!setting) return;

    setSaving(true);
    setErrors({});

    try {
      const res = await payrollSettingService.update(setting.key, {
        value: setting.type === 'list' ? value : setting.type === 'enum' ? value : Number(value),
        effective_from: effectiveFrom,
        reason: reason.trim(),
      });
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
    <Modal open title={`Change: ${setting.label}`} onClose={onClose}>
      <form onSubmit={submit}>
        <p className="mb-4 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600">
          Now: <span className="font-medium text-gray-900">{displayValue(setting, setting.value)}</span>
        </p>

        {setting.type === 'enum' && (
          <FormField label="New value" error={errors.value?.[0]}>
            <select className="input" value={String(value)} onChange={(e) => setValue(e.target.value)} required>
              {setting.options.map((o) => (
                <option key={o.value} value={o.value}>{o.label}</option>
              ))}
            </select>
          </FormField>
        )}

        {(setting.type === 'int' || setting.type === 'decimal') && (
          <FormField
            label={setting.unit ? `New value (${setting.unit})` : 'New value'}
            error={errors.value?.[0]}
            hint={setting.min !== null && setting.max !== null ? `Between ${setting.min} and ${setting.max}.` : undefined}
          >
            <input
              type="number"
              className="input"
              value={String(value)}
              min={setting.min ?? undefined}
              max={setting.max ?? undefined}
              step={setting.type === 'int' ? 1 : 0.01}
              onChange={(e) => setValue(e.target.value)}
              required
            />
          </FormField>
        )}

        {setting.type === 'list' && (
          <div className="mb-4">
            <span className="mb-1.5 block text-sm font-medium text-gray-700">New order (first is taken first)</span>
            <ol className="space-y-1.5">
              {order.map((code, index) => (
                <li
                  key={code}
                  className="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm"
                >
                  <span className="w-5 text-gray-400">{index + 1}</span>
                  <span className="flex-1 font-medium text-gray-800">
                    {setting.options.find((o) => o.value === code)?.label ?? code}
                  </span>
                  <button
                    type="button"
                    aria-label="Move up"
                    disabled={index === 0}
                    onClick={() => move(index, -1)}
                    className="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30"
                  >
                    <ArrowUp className="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    aria-label="Move down"
                    disabled={index === order.length - 1}
                    onClick={() => move(index, 1)}
                    className="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30"
                  >
                    <ArrowDown className="h-4 w-4" />
                  </button>
                </li>
              ))}
            </ol>
            {errors.value?.[0] && <span className="mt-1 block text-xs text-red-600">{errors.value[0]}</span>}
          </div>
        )}

        <FormField
          label="Starts on"
          error={errors.effective_from?.[0]}
          hint="Payroll periods that end on or after this date use the new value."
        >
          <input
            type="date"
            className="input"
            value={effectiveFrom}
            onChange={(e) => setEffectiveFrom(e.target.value)}
            required
          />
        </FormField>

        <FormField label="Reason" error={errors.reason?.[0]} hint="Required. It is saved in the audit log.">
          <textarea
            className="input min-h-20 resize-y"
            value={reason}
            maxLength={255}
            onChange={(e) => setReason(e.target.value)}
            required
          />
        </FormField>

        <div className="mt-2 flex justify-end gap-2">
          <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
          <Button type="submit" loading={saving}>Save change</Button>
        </div>
      </form>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* History of a setting                                                */
/* ------------------------------------------------------------------ */

function HistoryModal({ setting, onClose }: { setting: PayrollSetting | null; onClose: () => void }) {
  const toast = useToast();
  const [rows, setRows] = useState<PayrollSettingHistoryRow[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!setting) return;

    let cancelled = false;
    setLoading(true);
    setRows([]);

    payrollSettingService
      .history(setting.key)
      .then((res) => !cancelled && setRows(res.data))
      .catch((err) => !cancelled && toast.error(getErrorMessage(err)))
      .finally(() => !cancelled && setLoading(false));

    return () => {
      cancelled = true;
    };
  }, [setting, toast]);

  if (!setting) return null;

  return (
    <Modal open title={`History: ${setting.label}`} onClose={onClose} size="lg">
      <div className="overflow-x-auto">
        <table className="w-full min-w-[480px] text-left text-sm">
          <thead className="text-xs font-medium text-gray-500">
            <tr className="border-b border-gray-200">
              <th className="py-2 pr-3">Starts on</th>
              <th className="py-2 pr-3">Value</th>
              <th className="py-2 pr-3">Changed by</th>
              <th className="py-2">Reason</th>
            </tr>
          </thead>
          <tbody>
            {loading ? (
              <tr><td colSpan={4} className="py-8 text-center text-gray-400">Loading...</td></tr>
            ) : rows.length ? (
              rows.map((row) => (
                <tr key={row.id} className="border-b border-gray-100 align-top last:border-0">
                  <td className="whitespace-nowrap py-2 pr-3 text-gray-700">
                    {formatDate(row.effective_from)}
                    {row.is_upcoming && (
                      <span className="ml-2 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20">
                        Upcoming
                      </span>
                    )}
                  </td>
                  <td className="py-2 pr-3 font-medium text-gray-900">{displayValue(setting, row.value)}</td>
                  <td className="py-2 pr-3 text-gray-600">
                    {row.updated_by ?? 'System'}
                    <span className="block text-xs text-gray-400">{formatDateTime(row.updated_at)}</span>
                  </td>
                  <td className="py-2 text-gray-600 [overflow-wrap:anywhere]">{row.reason ?? '—'}</td>
                </tr>
              ))
            ) : (
              <tr><td colSpan={4} className="py-8 text-center text-gray-400">No history yet.</td></tr>
            )}
          </tbody>
        </table>
      </div>

      <div className="mt-4 flex justify-end">
        <Button variant="secondary" onClick={onClose}>Close</Button>
      </div>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

export default function PayrollSettings() {
  const toast = useToast();

  const [settings, setSettings] = useState<PayrollSetting[]>([]);
  const [loading, setLoading] = useState(true);
  const [editing, setEditing] = useState<PayrollSetting | null>(null);
  const [viewing, setViewing] = useState<PayrollSetting | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await payrollSettingService.list();
      setSettings(res.data.settings);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [toast]);

  useEffect(() => {
    load();
  }, [load]);

  const groups = GROUP_ORDER.map((name) => ({
    name,
    items: settings.filter((s) => s.group === name),
  })).filter((g) => g.items.length > 0);

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Payroll Settings</h2>
        <p className="text-sm text-gray-500">
          The rules the payroll computation reads. Every change starts on a date you choose, needs a reason, and is
          saved in the audit log. Old values are kept, so a payroll period always uses the rule that was in force on
          its dates.
        </p>
      </div>

      {loading ? (
        <p className="rounded-2xl border border-gray-200 bg-white py-10 text-center text-sm text-gray-400 shadow-sm">
          Loading...
        </p>
      ) : (
        <div className="space-y-6">
          {groups.map((group) => (
            <section key={group.name} className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
              <h3 className="border-b border-gray-100 bg-gray-50 px-5 py-3 text-sm font-semibold text-gray-700">
                {group.name}
              </h3>

              <ul>
                {group.items.map((setting) => (
                  <li
                    key={setting.key}
                    className="flex flex-col gap-3 border-t border-gray-100 px-5 py-4 first:border-t-0 md:flex-row md:items-start md:justify-between"
                  >
                    <div className="min-w-0 flex-1">
                      <p className="font-medium text-gray-900">{setting.label}</p>
                      <p className="mt-0.5 text-xs text-gray-500">{setting.description}</p>

                      <p className="mt-2 text-sm text-gray-800 [overflow-wrap:anywhere]">
                        <span className="font-semibold">{displayValue(setting, setting.value)}</span>
                      </p>
                      <p className="mt-0.5 text-xs text-gray-400">
                        {setting.updated_by ? `Set by ${setting.updated_by}` : 'Starting value'}
                        {setting.effective_from && setting.updated_by ? ` · since ${formatDate(setting.effective_from)}` : ''}
                        {setting.reason && setting.updated_by ? ` · ${setting.reason}` : ''}
                      </p>

                      {setting.upcoming && (
                        <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                          From {formatDate(setting.upcoming.effective_from)}:{' '}
                          <span className="font-semibold">{displayValue(setting, setting.upcoming.value)}</span>
                          {setting.upcoming.reason ? ` (${setting.upcoming.reason})` : ''}
                        </p>
                      )}
                    </div>

                    <div className="flex shrink-0 gap-2">
                      <Button variant="secondary" onClick={() => setViewing(setting)}>
                        <History className="h-4 w-4" />
                        History
                      </Button>
                      <Button onClick={() => setEditing(setting)}>
                        <Pencil className="h-4 w-4" />
                        Change
                      </Button>
                    </div>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      )}

      <ChangeModal setting={editing} onClose={() => setEditing(null)} onSaved={load} />
      <HistoryModal setting={viewing} onClose={() => setViewing(null)} />
    </div>
  );
}