import { Info, Save } from 'lucide-react';
import { useCallback, useEffect, useState, type FormEvent, type ReactNode } from 'react';
import Button from '../../components/Button/Button';
import FormField from '../../components/FormField/FormField';
import OwnDocuments from '../../components/personnel/OwnDocuments';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage, getValidationErrors } from '../../lib/getErrorMessage';
import { fullName, initials } from '../../lib/leave';
import { personnelFileService } from '../../services/employee/personnelFileService';
import type { PersonnelFile } from '../../types/admin/personnel';
import type { ValidationErrors } from '../../types/api';
import type { EmployeeOwnRecord, EmployeePersonnelPayload } from '../../types/employee/personnel';

function Item({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{children || '—'}</dd>
    </div>
  );
}

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
  return (
    <section className="mb-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
      <h3 className="text-base font-semibold text-gray-900">{title}</h3>
      {description && <p className="mt-0.5 mb-4 text-sm text-gray-500">{description}</p>}
      {!description && <div className="mb-4" />}
      {children}
    </section>
  );
}

const toForm = (e: EmployeeOwnRecord): EmployeePersonnelPayload => ({
  contact: e.contact ?? '',
  houseBlock: e.houseBlock ?? '',
  street: e.street ?? '',
  subdivision: e.subdivision ?? '',
  barangay: e.barangay ?? '',
  city_muntinlupa: e.city_muntinlupa ?? '',
  province: e.province ?? '',
  zip_code: e.zip_code ?? '',
  emergency_contact_name: e.emergency_contact_name ?? '',
  emergency_contact_relationship: e.emergency_contact_relationship ?? '',
  emergency_contact_number: e.emergency_contact_number ?? '',
});

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */

/**
 * Employee portal > Manage 201 Files > My 201 File
 * Role-Permission Matrix (Employee): Own, limited fields.
 * - Editable: contact number, address, emergency contact.
 * - Everything else (name, employment details, government IDs, salary) is HR-only.
 * - Documents: add any, view / download, and edit / replace / remove only certification, training
 *   certificates, academic TOR / diploma and medical certificate. Contracts and government IDs
 *   are locked until HR changes them.
 */
export default function EmployeeMyPersonnelFile() {
  const toast = useToast();

  const [employee, setEmployee] = useState<EmployeeOwnRecord | null>(null);
  const [files, setFiles] = useState<PersonnelFile[]>([]);
  const [form, setForm] = useState<EmployeePersonnelPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [errors, setErrors] = useState<ValidationErrors>({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await personnelFileService.mine();
      setEmployee(res.data.employee);
      setFiles(res.data.files);
      setForm(toForm(res.data.employee));
      setError('');
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const fieldError = (key: string) => errors[key]?.[0];

  function set<K extends keyof EmployeePersonnelPayload>(key: K, value: string) {
    setForm((current) => (current ? { ...current, [key]: value } : current));
  }

  const dirty = employee && form ? JSON.stringify(toForm(employee)) !== JSON.stringify(form) : false;

  async function save(e: FormEvent) {
    e.preventDefault();
    if (!form) return;

    setSaving(true);
    setErrors({});
    setFormError('');

    try {
      const res = await personnelFileService.update(form);
      setEmployee(res.data);
      setForm(toForm(res.data));
      toast.success(res.message);
    } catch (err) {
      const validation = getValidationErrors(err);
      if (Object.keys(validation).length) setErrors(validation);
      else setFormError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  }

  if (loading) return <p className="py-10 text-center text-gray-400">Loading...</p>;

  if (error || !employee || !form) {
    return (
      <div>
        <h2 className="text-2xl font-semibold tracking-tight">My 201 File</h2>
        <p className="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
          {error || 'Your 201 file could not be found.'}
        </p>
      </div>
    );
  }

  return (
    <div className="overflow-x-clip">
      <div className="mb-6 flex min-w-0 items-center gap-4">
        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-red-100 text-sm font-semibold text-red-700">
          {initials(employee.user)}
        </div>
        <div className="min-w-0">
          <h2 className="truncate text-2xl font-semibold tracking-tight">My 201 File</h2>
          <p className="truncate text-sm text-gray-500">
            {fullName(employee.user)} · {employee.employment_id} · {employee.department?.department_name ?? '—'}
            {employee.unit_section ? ` · ${employee.unit_section.unit_section_name}` : ''}
            {employee.position ? ` · ${employee.position.position_title}` : ''}
          </p>
        </div>
      </div>

      <div className="mb-6 flex items-start gap-2 rounded-xl bg-blue-50 px-4 py-3 text-sm text-blue-800">
        <Info className="mt-0.5 h-4 w-4 shrink-0" />
        <p>
          You can update your contact number, address and emergency contact. Other details, such as your name,
          employment details and government IDs, can only be changed by HR.
        </p>
      </div>

      {/* Read only */}
      <Section title="Employment information" description="Managed by HR. Contact HR if something is not correct.">
        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <Item label="Full name">{fullName(employee.user)}</Item>
          <Item label="Email">{employee.user?.email ?? ''}</Item>
          <Item label="Employee ID">{employee.employment_id}</Item>
          <Item label="Department">{employee.department?.department_name ?? ''}</Item>
          <Item label="Unit / Section">{employee.unit_section?.unit_section_name ?? ''}</Item>
          <Item label="Position">{employee.position?.position_title ?? ''}</Item>
          <Item label="Employment status">{employee.employment_status ?? ''}</Item>
          <Item label="Date hired">{employee.date_hired ? formatDate(employee.date_hired) : ''}</Item>
        </dl>
      </Section>

      {/* Editable */}
      <form onSubmit={save}>
        {formError && <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{formError}</p>}

        <Section title="Contact number">
          <div className="grid gap-x-4 sm:grid-cols-2">
            <FormField label="Contact number" error={fieldError('contact')}>
              <input
                className="input"
                type="tel"
                value={form.contact}
                maxLength={30}
                placeholder="09XX XXX XXXX"
                onChange={(e) => set('contact', e.target.value)}
              />
            </FormField>
          </div>
        </Section>

        <Section title="Address">
          <div className="grid gap-x-4 sm:grid-cols-2">
            <FormField label="House / Block / Lot no." error={fieldError('houseBlock')}>
              <input className="input" value={form.houseBlock} maxLength={255} onChange={(e) => set('houseBlock', e.target.value)} />
            </FormField>
            <FormField label="Street" error={fieldError('street')}>
              <input className="input" value={form.street} maxLength={255} onChange={(e) => set('street', e.target.value)} />
            </FormField>
            <FormField label="Subdivision" error={fieldError('subdivision')}>
              <input className="input" value={form.subdivision} maxLength={255} onChange={(e) => set('subdivision', e.target.value)} />
            </FormField>
            <FormField label="Barangay" error={fieldError('barangay')}>
              <input className="input" value={form.barangay} maxLength={255} onChange={(e) => set('barangay', e.target.value)} />
            </FormField>
            <FormField label="City / Municipality" error={fieldError('city_muntinlupa')}>
              <input className="input" value={form.city_muntinlupa} maxLength={255} onChange={(e) => set('city_muntinlupa', e.target.value)} />
            </FormField>
            <FormField label="Province" error={fieldError('province')}>
              <input className="input" value={form.province} maxLength={255} onChange={(e) => set('province', e.target.value)} />
            </FormField>
            <FormField label="ZIP code" error={fieldError('zip_code')}>
              <input className="input" value={form.zip_code} maxLength={10} onChange={(e) => set('zip_code', e.target.value)} />
            </FormField>
          </div>
        </Section>

        <Section title="Emergency contact" description="The person HR should contact in case of an emergency.">
          <div className="grid gap-x-4 sm:grid-cols-2">
            <FormField label="Full name" error={fieldError('emergency_contact_name')}>
              <input
                className="input"
                value={form.emergency_contact_name}
                maxLength={255}
                onChange={(e) => set('emergency_contact_name', e.target.value)}
              />
            </FormField>
            <FormField label="Relationship" error={fieldError('emergency_contact_relationship')}>
              <input
                className="input"
                value={form.emergency_contact_relationship}
                maxLength={100}
                placeholder="e.g. Spouse, Parent, Sibling"
                onChange={(e) => set('emergency_contact_relationship', e.target.value)}
              />
            </FormField>
            <FormField label="Contact number" error={fieldError('emergency_contact_number')}>
              <input
                className="input"
                type="tel"
                value={form.emergency_contact_number}
                maxLength={30}
                placeholder="09XX XXX XXXX"
                onChange={(e) => set('emergency_contact_number', e.target.value)}
              />
            </FormField>
          </div>
        </Section>

        <div className="mb-8 flex justify-end gap-2">
          <Button
            type="button"
            variant="secondary"
            disabled={!dirty || saving}
            onClick={() => {
              setForm(toForm(employee));
              setErrors({});
              setFormError('');
            }}
          >
            Reset
          </Button>
          <Button type="submit" loading={saving} disabled={!dirty}>
            <Save className="h-4 w-4" />
            Save changes
          </Button>
        </div>
      </form>

      {/* Documents: add any, edit / replace / remove only the allowed types */}
      <OwnDocuments
        service={personnelFileService}
        files={files}
        onChanged={load}
        heading={
          <div>
            <h3 className="text-base font-semibold text-gray-900">My documents</h3>
            <p className="mt-0.5 text-sm text-gray-500">The documents in your 201 file.</p>
          </div>
        }
      />
    </div>
  );
}