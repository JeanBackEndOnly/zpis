import { AlertTriangle, ArrowLeft, CheckCircle2, Info, Pencil } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import Button from '../../components/Button/Button';
import FormField from '../../components/FormField/FormField';
import Modal from '../../components/Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { formatDay, frequencyLabels, methodLabels, peso, salaryTypeLabels, taxLabels } from '../../lib/payProfile';
import { payProfileService } from '../../services/payProfileService';
import type { PayProfile, PayProfileDetail, PayProfilePayload } from '../../types/payProfile';

/* ------------------------------------------------------------------ */
/* Small pieces                                                        */
/* ------------------------------------------------------------------ */

function Card({ title, action, children }: { title: string; action?: React.ReactNode; children: React.ReactNode }) {
  return (
    <section className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
      <div className="mb-4 flex items-center justify-between gap-3">
        <h3 className="text-base font-semibold">{title}</h3>
        {action}
      </div>
      {children}
    </section>
  );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-gray-900">{children}</dd>
    </div>
  );
}

const yesNo = (value: boolean) => (value ? 'Yes' : 'No');

const historyStyles = {
  current: 'bg-green-50 text-green-700 ring-green-600/20',
  upcoming: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  past: 'bg-gray-50 text-gray-600 ring-gray-500/20',
};

const historyLabels = { current: 'In force', upcoming: 'Starts later', past: 'Past' };

/* ------------------------------------------------------------------ */
/* Edit pay setup                                                      */
/* ------------------------------------------------------------------ */

function toForm(profile: PayProfile): PayProfilePayload {
  return {
    pay_frequency: profile.pay_frequency,
    payment_method: profile.payment_method,
    bank_name: profile.bank_name ?? '',
    account_number: '', // never sent back: blank keeps the saved number
    tax_setting: profile.tax_setting,
    sss_applicable: profile.sss_applicable,
    philhealth_applicable: profile.philhealth_applicable,
    pagibig_applicable: profile.pagibig_applicable,
    separation_date: profile.separation_date ?? '',
  };
}

type EditProps = {
  employeeId: number;
  detail: PayProfileDetail;
  onClose: () => void;
  onSaved: (detail: PayProfileDetail) => void;
};

// The form is only mounted while the modal is open, so it always starts from the saved values
function EditModal({ open, ...props }: EditProps & { open: boolean }) {
  return (
    <Modal open={open} title="Edit pay setup" onClose={props.onClose} size="lg">
      <EditForm {...props} />
    </Modal>
  );
}

function EditForm({ employeeId, detail, onClose, onSaved }: EditProps) {
  const toast = useToast();
  const [form, setForm] = useState<PayProfilePayload>(toForm(detail.profile));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  const isBank = form.payment_method === 'bank';

  async function submit(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});

    try {
      const res = await payProfileService.update(employeeId, {
        ...form,
        bank_name: isBank ? form.bank_name || null : null,
        account_number: isBank ? form.account_number || null : null,
        separation_date: form.separation_date || null,
      });
      toast.success(res.message);
      onSaved(res.data);
      onClose();
    } catch (err) {
      const fieldErrors = getValidationErrors(err);
      setErrors(fieldErrors);
      if (Object.keys(fieldErrors).length === 0) toast.error(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  const checkbox = (key: 'sss_applicable' | 'philhealth_applicable' | 'pagibig_applicable', label: string) => (
    <label className="flex items-center gap-2 text-sm text-gray-700">
      <input
        type="checkbox"
        className="h-4 w-4 rounded border-gray-300 text-red-600 focus:ring-red-500"
        checked={form[key]}
        onChange={(e) => setForm({ ...form, [key]: e.target.checked })}
      />
      {label}
    </label>
  );

  return (
    <form onSubmit={submit}>
      <div className="grid gap-x-4 sm:grid-cols-2">
        <FormField label="Pay frequency" error={errors.pay_frequency?.[0]}>
          <select
            className="input"
            value={form.pay_frequency}
            onChange={(e) => setForm({ ...form, pay_frequency: e.target.value as PayProfilePayload['pay_frequency'] })}
          >
            {detail.options.pay_frequencies.map((o) => (
              <option key={o.value} value={o.value}>{o.label}</option>
            ))}
          </select>
        </FormField>

        <FormField label="Payment method" error={errors.payment_method?.[0]}>
          <select
            className="input"
            value={form.payment_method}
            onChange={(e) => setForm({ ...form, payment_method: e.target.value as PayProfilePayload['payment_method'] })}
          >
            {detail.options.payment_methods.map((o) => (
              <option key={o.value} value={o.value}>{o.label}</option>
            ))}
          </select>
        </FormField>

        {isBank && (
          <>
            <FormField label="Bank name" error={errors.bank_name?.[0]}>
              <input
                className="input"
                maxLength={100}
                value={form.bank_name ?? ''}
                onChange={(e) => setForm({ ...form, bank_name: e.target.value })}
              />
            </FormField>

            <FormField
              label="Account number"
              error={errors.account_number?.[0]}
              hint={
                detail.profile.has_account_number
                  ? `Saved: ${detail.profile.account_number}. Leave blank to keep it.`
                  : 'Stored encrypted. Only the last four digits are ever shown.'
              }
            >
              <input
                className="input"
                maxLength={50}
                autoComplete="off"
                value={form.account_number ?? ''}
                onChange={(e) => setForm({ ...form, account_number: e.target.value })}
              />
            </FormField>
          </>
        )}

        <FormField label="Tax" error={errors.tax_setting?.[0]}>
          <select
            className="input"
            value={form.tax_setting}
            onChange={(e) => setForm({ ...form, tax_setting: e.target.value as PayProfilePayload['tax_setting'] })}
          >
            {detail.options.tax_settings.map((o) => (
              <option key={o.value} value={o.value}>{o.label}</option>
            ))}
          </select>
        </FormField>

        <FormField
          label="Separation date"
          error={errors.separation_date?.[0]}
          hint="Leave empty while the employee is still working."
        >
          <input
            type="date"
            className="input"
            value={form.separation_date ?? ''}
            onChange={(e) => setForm({ ...form, separation_date: e.target.value })}
          />
        </FormField>
      </div>

      <div className="mb-4">
        <span className="mb-1.5 block text-sm font-medium text-gray-700">Contributions that apply</span>
        <div className="flex flex-wrap gap-x-6 gap-y-2">
          {checkbox('sss_applicable', 'SSS')}
          {checkbox('philhealth_applicable', 'PhilHealth')}
          {checkbox('pagibig_applicable', 'Pag-IBIG')}
        </div>
      </div>

      <div className="mt-2 flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={onClose}>Cancel</Button>
        <Button type="submit" loading={saving}>Save</Button>
      </div>
    </form>
  );
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

export default function PayProfileDetailPage() {
  const toast = useToast();
  const params = useParams();
  const employeeId = Number(params.employeeId);

  const [detail, setDetail] = useState<PayProfileDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [editOpen, setEditOpen] = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await payProfileService.show(employeeId);
      setDetail(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [employeeId, toast]);

  useEffect(() => {
    load();
  }, [load]);

  const back = (
    <Link to="/payroll/pay-profiles" className="mb-4 inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-red-700">
      <ArrowLeft className="h-4 w-4" />
      Pay Profiles and Rates
    </Link>
  );

  if (loading) return <div>{back}<p className="py-10 text-center text-gray-400">Loading...</p></div>;
  if (!detail) return <div>{back}<p className="py-10 text-center text-gray-400">This pay profile could not be loaded.</p></div>;

  const { employee, profile, rate, completeness } = detail;
  const complete = completeness.status === 'complete';

  return (
    <div>
      {back}

      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">{employee.full_name}</h2>
          <p className="text-sm text-gray-500">
            {employee.employment_id}
            {employee.position ? ` · ${employee.position}` : ''}
            {employee.department ? ` · ${employee.department}` : ''}
            {employee.unit_section ? ` / ${employee.unit_section}` : ''}
          </p>
        </div>
        <Button onClick={() => setEditOpen(true)}>
          <Pencil className="h-4 w-4" />
          Edit pay setup
        </Button>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        {/* Completeness */}
        <Card title="Ready for payroll?">
          {complete ? (
            <p className="flex items-center gap-2 text-sm text-green-700">
              <CheckCircle2 className="h-5 w-5" />
              Nothing is missing. This employee can be included in a payroll run.
            </p>
          ) : (
            <ul className="space-y-2">
              {completeness.issues.map((issue) => (
                <li key={issue.code} className="flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                  <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                  {issue.message}
                </li>
              ))}
            </ul>
          )}
        </Card>

        {/* Current rate */}
        <Card title={`Rate in force on ${formatDay(detail.as_of)}`}>
          {rate ? (
            <>
              <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <Field label="Salary type">{salaryTypeLabels[rate.salary_type]}</Field>
                <Field label="Basic salary">{peso(rate.basic_salary)}</Field>
                <Field label="Daily rate">{peso(rate.daily_rate)}</Field>
                <Field label="Hourly rate">{peso(rate.hourly_rate)}</Field>
              </dl>
              <p className="mt-3 text-xs text-gray-500">
                Effective {formatDay(rate.date_effective)}.{' '}
                {rate.salary_type === 'Commission'
                  ? 'Commission has no fixed daily or hourly rate.'
                  : `Worked out with ${detail.rates_basis.working_days_divisor} working days a year and ${detail.rates_basis.hours_per_day} hours a day (Payroll Settings).`}
              </p>
            </>
          ) : (
            <p className="text-sm text-gray-500">No salary is set yet.</p>
          )}
          <p className="mt-3 flex items-start gap-2 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">
            <Info className="mt-0.5 h-4 w-4 shrink-0" />
            {detail.salary_note}
          </p>
        </Card>

        {/* Pay setup */}
        <Card title="Pay setup">
          <dl className="grid grid-cols-2 gap-4">
            <Field label="Pay frequency">{frequencyLabels[profile.pay_frequency]}</Field>
            <Field label="Payment method">{methodLabels[profile.payment_method]}</Field>
            {profile.payment_method === 'bank' && (
              <>
                <Field label="Bank">{profile.bank_name ?? '—'}</Field>
                <Field label="Account number">{profile.account_number ?? '—'}</Field>
              </>
            )}
            <Field label="Tax">{taxLabels[profile.tax_setting]}</Field>
            <Field label="Separation date">{formatDay(profile.separation_date)}</Field>
            <Field label="SSS applies">{yesNo(profile.sss_applicable)}</Field>
            <Field label="PhilHealth applies">{yesNo(profile.philhealth_applicable)}</Field>
            <Field label="Pag-IBIG applies">{yesNo(profile.pagibig_applicable)}</Field>
          </dl>
          {profile.updated_at && (
            <p className="mt-4 text-xs text-gray-400">
              Last changed {new Date(profile.updated_at).toLocaleString()}
              {profile.updated_by ? ` by ${profile.updated_by}` : ''}
            </p>
          )}
        </Card>

        {/* Government IDs */}
        <Card title="Government ID numbers">
          <dl className="grid grid-cols-2 gap-4">
            <Field label="SSS">{employee.sss_no ?? <span className="text-amber-700">Missing</span>}</Field>
            <Field label="PhilHealth">{employee.philhealth_no ?? <span className="text-amber-700">Missing</span>}</Field>
            <Field label="Pag-IBIG">{employee.pagibig_no ?? <span className="text-amber-700">Missing</span>}</Field>
            <Field label="TIN">{employee.tin_no ?? <span className="text-amber-700">Missing</span>}</Field>
          </dl>
          <p className="mt-4 text-xs text-gray-400">
            Only the last four characters are shown. Numbers are entered in the employee profile by HR or Admin.
          </p>
        </Card>
      </div>

      {/* Salary history */}
      <div className="mt-4">
        <Card title="Salary and rate history">
          <div className="-mx-5 overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-gray-50 text-xs font-medium text-gray-500">
                <tr>
                  <th className="px-5 py-3">Effective</th>
                  <th className="px-5 py-3">Type</th>
                  <th className="px-5 py-3">Basic salary</th>
                  <th className="px-5 py-3">Daily rate</th>
                  <th className="px-5 py-3">Hourly rate</th>
                  <th className="px-5 py-3">Status</th>
                </tr>
              </thead>
              <tbody>
                {detail.salary_history.length ? (
                  detail.salary_history.map((row) => (
                    <tr key={row.id} className="border-t border-gray-100">
                      <td className="whitespace-nowrap px-5 py-3 text-gray-600">{formatDay(row.date_effective)}</td>
                      <td className="px-5 py-3 text-gray-600">{salaryTypeLabels[row.salary_type]}</td>
                      <td className="whitespace-nowrap px-5 py-3 font-medium text-gray-900">{peso(row.basic_salary)}</td>
                      <td className="whitespace-nowrap px-5 py-3 text-gray-600">{peso(row.daily_rate)}</td>
                      <td className="whitespace-nowrap px-5 py-3 text-gray-600">{peso(row.hourly_rate)}</td>
                      <td className="px-5 py-3">
                        <span
                          className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${historyStyles[row.status]}`}
                        >
                          {historyLabels[row.status]}
                        </span>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={6} className="px-5 py-8 text-center text-gray-400">No salary has been entered yet.</td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </Card>
      </div>

      <EditModal
        open={editOpen}
        employeeId={employeeId}
        detail={detail}
        onClose={() => setEditOpen(false)}
        onSaved={setDetail}
      />
    </div>
  );
}