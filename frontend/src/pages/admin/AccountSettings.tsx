import { Briefcase, CalendarDays, Eye, EyeOff, KeyRound, ShieldCheck, UserRound } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import Badge from '../../components/Badge/Badge';
import Button from '../../components/Button/Button';
import FormField from '../../components/FormField/FormField';
import LeaveCreditsSection from '../../components/account/LeaveCreditsSection';
import Tabs, { type TabItem } from '../../components/Tabs/Tabs';
import { useAuth } from '../../features/auth/useAuth';
import { useSectionForm } from '../../hooks/useSectionForm';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { accountService } from '../../services/accountService';
import {
  adminAccountEmploymentService,
  type AdminOwnEmployment,
} from '../../services/admin/accountEmploymentService';
import type { AccountProfile } from '../../types/account';

type TabId = 'profile' | 'employment' | 'leave-credits' | 'password';

const tabs: TabItem<TabId>[] = [
  { id: 'profile', label: 'Profile', icon: UserRound },
  { id: 'employment', label: 'Employment Details', shortLabel: 'Employment', icon: Briefcase },
  { id: 'leave-credits', label: 'Leave Credits', shortLabel: 'Credits', icon: CalendarDays },
  { id: 'password', label: 'Change Password', shortLabel: 'Password', icon: KeyRound },
];

const roleLabel = (role: string) => (role === 'hr' ? 'HR' : role.charAt(0).toUpperCase() + role.slice(1));

export default function AccountSettings() {
  const [tab, setTab] = useState<TabId>('profile');
  const [profile, setProfile] = useState<AccountProfile | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    accountService
      .profile()
      .then((res) => setProfile(res.data))
      .catch((err) => setError(getErrorMessage(err)));
  }, []);

  return (
    <div>
      <h2 className="text-2xl font-semibold tracking-tight">Account Settings</h2>
      <p className="mt-1 text-sm text-gray-500">Manage your profile, employment details and keep your account secure.</p>

      <div className="mt-6 rounded-2xl border border-gray-200 bg-white shadow-sm">
        <Tabs tabs={tabs} active={tab} onChange={setTab} />

        <div className="p-6">
          {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}
          {!error && !profile && <p className="text-sm text-gray-500">Loading...</p>}

          {profile && tab === 'profile' && <ProfileSection profile={profile} onSaved={setProfile} />}
          {profile && tab === 'employment' && <EmploymentSection />}
          {profile && tab === 'leave-credits' && <LeaveCreditsSection credits={profile.leave_credits} />}
          {profile && tab === 'password' && <PasswordSection />}
        </div>
      </div>
    </div>
  );
}

/* ----------------------------------------------------------------- Profile */

function ProfileSection({ profile, onSaved }: { profile: AccountProfile; onSaved: (p: AccountProfile) => void }) {
  const { refresh } = useAuth();
  const toast = useToast();
  const canEdit = (field: string) => profile.editable.includes(field);

  const form = useSectionForm(
    {
      first_name: profile.first_name,
      middle_name: profile.middle_name ?? '',
      last_name: profile.last_name,
      suffix: profile.suffix ?? '',
      email: profile.email,
      contact: profile.contact ?? '',
    },
    async (values) => {
      // Send only the fields this user is allowed to change
      const payload = Object.fromEntries(Object.entries(values).filter(([key]) => canEdit(key)));
      const res = await accountService.updateProfile(payload);
      onSaved(res.data);
      await refresh(); // update the name shown in the header
      toast.success(res.message);
    },
  );

  const initials = `${profile.first_name[0] ?? ''}${profile.last_name[0] ?? ''}`.toUpperCase();

  return (
    <div className="grid gap-8 lg:grid-cols-[18rem_1fr]">
      {/* Summary */}
      <div className="flex flex-col items-center self-start rounded-2xl bg-gray-50 p-6 text-center">
        <div className="flex h-20 w-20 items-center justify-center rounded-full bg-red-100 text-2xl font-semibold text-red-700 ring-4 ring-red-50">
          {initials}
        </div>
        <h3 className="mt-3 font-semibold">{profile.full_name}</h3>
        <p className="text-sm text-gray-500">{profile.position ?? 'No position yet'}</p>
        <div className="mt-3">
          <Badge>{roleLabel(profile.user_role)}</Badge>
        </div>
        <dl className="mt-5 w-full space-y-2 border-t border-gray-200 pt-4 text-left text-sm">
          <Info label="Employee ID" value={profile.employment_id} />
          <Info label="Department" value={profile.department} />
          <Info label="Unit" value={profile.unit_section} />
        </dl>
      </div>

      {/* Form */}
      <form onSubmit={form.submit}>
        {form.formError && (
          <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{form.formError}</p>
        )}

        <div className="grid gap-x-4 sm:grid-cols-2">
          <Field form={form} name="first_name" label="First name" disabled={!canEdit('first_name')} />
          <Field form={form} name="middle_name" label="Middle name (optional)" disabled={!canEdit('middle_name')} required={false} />
          <Field form={form} name="last_name" label="Last name" disabled={!canEdit('last_name')} />
          <Field form={form} name="suffix" label="Suffix (optional)" disabled={!canEdit('suffix')} required={false} placeholder="Jr., III" />
          <div className="sm:col-span-2">
            <Field
              form={form}
              name="email"
              label="Email"
              type="email"
              disabled={!canEdit('email')}
              hint={canEdit('email') ? 'You will use this email to log in.' : 'Ask HR or an administrator to change this.'}
            />
          </div>
          <div className="sm:col-span-2">
            <Field form={form} name="contact" label="Contact number (optional)" required={false} placeholder="09XX XXX XXXX" />
          </div>
        </div>

        <div className="mt-2 flex justify-end">
          <Button type="submit" loading={form.saving}>Save changes</Button>
        </div>
      </form>
    </div>
  );
}

function Info({ label, value }: { label: string; value: string | null }) {
  return (
    <div className="flex justify-between gap-3">
      <dt className="text-gray-500">{label}</dt>
      <dd className="text-right font-medium text-gray-900">{value ?? '—'}</dd>
    </div>
  );
}

interface FieldProps {
  form: ReturnType<typeof useSectionForm>;
  name: string;
  label: string;
  type?: 'text' | 'email';
  disabled?: boolean;
  required?: boolean;
  placeholder?: string;
  hint?: string;
}

function Field({ form, name, label, type = 'text', disabled, required = true, placeholder, hint }: FieldProps) {
  return (
    <FormField label={label} error={form.errors[name]?.[0]} hint={hint}>
      <input
        className="input disabled:cursor-not-allowed disabled:bg-gray-50 disabled:text-gray-500"
        type={type}
        value={form.values[name] ?? ''}
        placeholder={placeholder}
        disabled={disabled}
        required={required && !disabled}
        onChange={(e) => form.set(name, e.target.value)}
      />
    </FormField>
  );
}

/* -------------------------------------------------------------- Employment */

const dateLabel = (value: string | null) =>
  value ? new Date(value).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : null;

function EmploymentSection() {
  const [employment, setEmployment] = useState<AdminOwnEmployment | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    adminAccountEmploymentService
      .get()
      .then((res) => setEmployment(res.data))
      .catch((err) => setError(getErrorMessage(err)));
  }, []);

  if (error) return <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>;
  if (!employment) return <p className="text-sm text-gray-500">Loading...</p>;

  return <EmploymentForm employment={employment} onSaved={setEmployment} />;
}

function EmploymentForm({
  employment,
  onSaved,
}: {
  employment: AdminOwnEmployment;
  onSaved: (e: AdminOwnEmployment) => void;
}) {
  const toast = useToast();

  const form = useSectionForm(
    {
      sss_no: employment.sss_no ?? '',
      philhealth_no: employment.philhealth_no ?? '',
      pagibig_no: employment.pagibig_no ?? '',
      tin_no: employment.tin_no ?? '',
      houseBlock: employment.houseBlock ?? '',
      street: employment.street ?? '',
      subdivision: employment.subdivision ?? '',
      barangay: employment.barangay ?? '',
      city_muntinlupa: employment.city_muntinlupa ?? '',
      province: employment.province ?? '',
      zip_code: employment.zip_code ?? '',
    },
    async (values) => {
      const res = await adminAccountEmploymentService.update(values);
      onSaved(res.data);
      toast.success(res.message);
    },
  );

  return (
    <div className="grid gap-8 lg:grid-cols-[18rem_1fr]">
      {/* Read-only employment info */}
      <div className="self-start rounded-2xl bg-gray-50 p-6">
        <h3 className="mb-1 font-semibold">Employment</h3>
        <p className="mb-4 text-xs text-gray-500">Change these in Manage Employee Profile.</p>
        <dl className="space-y-2 text-sm">
          <Info label="Employee ID" value={employment.employment_id} />
          <Info label="Status" value={employment.employment_status} />
          <Info label="Department" value={employment.department} />
          <Info label="Unit" value={employment.unit_section} />
          <Info label="Position" value={employment.position} />
          <Info label="Date hired" value={dateLabel(employment.date_hired)} />
        </dl>
      </div>

      {/* Editable: government IDs and address */}
      <form onSubmit={form.submit}>
        {form.formError && (
          <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{form.formError}</p>
        )}

        <h4 className="mb-4 border-b border-gray-100 pb-2 text-sm font-semibold text-gray-900">Government IDs</h4>
        <div className="mb-6 grid gap-x-4 sm:grid-cols-2">
          <Field form={form} name="sss_no" label="SSS no. (optional)" required={false} />
          <Field form={form} name="philhealth_no" label="PhilHealth no. (optional)" required={false} />
          <Field form={form} name="pagibig_no" label="Pag-IBIG no. (optional)" required={false} />
          <Field form={form} name="tin_no" label="TIN no. (optional)" required={false} />
        </div>

        <h4 className="mb-4 border-b border-gray-100 pb-2 text-sm font-semibold text-gray-900">Address</h4>
        <div className="grid gap-x-4 sm:grid-cols-2">
          <Field form={form} name="houseBlock" label="House / Block / Lot (optional)" required={false} />
          <Field form={form} name="street" label="Street (optional)" required={false} />
          <Field form={form} name="subdivision" label="Subdivision (optional)" required={false} />
          <Field form={form} name="barangay" label="Barangay (optional)" required={false} />
          <Field form={form} name="city_muntinlupa" label="City / Municipality (optional)" required={false} />
          <Field form={form} name="province" label="Province (optional)" required={false} />
          <Field form={form} name="zip_code" label="Zip code (optional)" required={false} />
        </div>

        <div className="mt-2 flex justify-end">
          <Button type="submit" loading={form.saving}>Save changes</Button>
        </div>
      </form>
    </div>
  );
}

/* ---------------------------------------------------------------- Password */

const emptyPasswords = { current_password: '', password: '', password_confirmation: '' };

function PasswordSection() {
  const toast = useToast();
  const form = useSectionForm(emptyPasswords, async (values) => {
    const res = await accountService.changePassword({
      current_password: values.current_password,
      password: values.password,
      password_confirmation: values.password_confirmation,
    });
    form.setValues(emptyPasswords);
    toast.success(res.message);
  });

  const mismatch =
    form.values.password_confirmation !== '' && form.values.password !== form.values.password_confirmation;

  function handleSubmit(e: FormEvent) {
    if (mismatch) {
      e.preventDefault();
      return;
    }
    form.submit(e);
  }

  return (
    <div className="grid gap-8 lg:grid-cols-[1fr_18rem]">
      <form onSubmit={handleSubmit} className="max-w-md">
        {form.formError && (
          <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{form.formError}</p>
        )}

        <PasswordInput
          label="Current password"
          value={form.values.current_password}
          error={form.errors.current_password?.[0]}
          autoComplete="current-password"
          onChange={(v) => form.set('current_password', v)}
        />
        <PasswordInput
          label="New password"
          value={form.values.password}
          error={form.errors.password?.[0]}
          hint="At least 8 characters."
          autoComplete="new-password"
          onChange={(v) => form.set('password', v)}
        />
        <PasswordInput
          label="Confirm new password"
          value={form.values.password_confirmation}
          error={mismatch ? 'The passwords do not match.' : undefined}
          autoComplete="new-password"
          onChange={(v) => form.set('password_confirmation', v)}
        />

        <div className="mt-2 flex justify-end">
          <Button type="submit" loading={form.saving}>Update password</Button>
        </div>
      </form>

      <aside className="self-start rounded-2xl bg-gray-50 p-5 text-sm text-gray-600">
        <div className="mb-2 flex items-center gap-2 font-medium text-gray-900">
          <ShieldCheck className="h-4 w-4 text-red-600" />
          Keep your account safe
        </div>
        <ul className="list-disc space-y-1.5 pl-5">
          <li>Use a password you do not use anywhere else.</li>
          <li>Do not share your password with anyone, including IT or HR.</li>
          <li>After a change, your other devices are signed out automatically.</li>
        </ul>
      </aside>
    </div>
  );
}

interface PasswordInputProps {
  label: string;
  value: string;
  error?: string;
  hint?: string;
  autoComplete: string;
  onChange: (value: string) => void;
}

function PasswordInput({ label, value, error, hint, autoComplete, onChange }: PasswordInputProps) {
  const [show, setShow] = useState(false);

  return (
    <FormField label={label} error={error} hint={hint}>
      <div className="relative">
        <input
          className="input pr-11"
          type={show ? 'text' : 'password'}
          value={value}
          required
          minLength={label.startsWith('Current') ? undefined : 8}
          autoComplete={autoComplete}
          onChange={(e) => onChange(e.target.value)}
        />
        <button
          type="button"
          onClick={() => setShow((s) => !s)}
          aria-label={show ? 'Hide password' : 'Show password'}
          title={show ? 'Hide password' : 'Show password'}
          className="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
        >
          {show ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
        </button>
      </div>
    </FormField>
  );
}