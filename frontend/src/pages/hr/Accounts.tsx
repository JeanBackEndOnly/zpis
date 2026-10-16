import Badge from '../../components/Badge/Badge';
import StatusBadge from '../../components/Badge/StatusBadge';
import CrudPage, { type Option } from '../../components/admin/CrudPage';
import { hrAccountService } from '../../services/hr/accountService';
import type { Employee, EmployeePayload } from '../../types/admin/employee';

// HR can only manage these roles (never Admin or HR)
// Only the admin can change the password of an existing account (Admin > Employees)
const roleOptions: Option[] = [
  { value: 'payroll', label: 'Payroll' },
  { value: 'head', label: 'Head' },
  { value: 'employee', label: 'Employee' },
];

const statusOptions: Option[] = [
  { value: 'Active', label: 'Active' },
  { value: 'Deactivated', label: 'Deactivated' },
  { value: 'Inactive', label: 'Inactive' },
];

const sexOptions: Option[] = [
  { value: 'male', label: 'Male' },
  { value: 'female', label: 'Female' },
];

const roleLabel = (role: string) => roleOptions.find((o) => o.value === role)?.label ?? role;

export default function Accounts() {
  return (
    <CrudPage<Employee, EmployeePayload>
      title="Account"
      service={hrAccountService}
      rowLabel={(r) => r.full_name}
      twoColumn
      // HR cannot archive accounts
      canRemove={() => false}
      filters={[
        { name: 'user_role', label: 'Roles', options: roleOptions },
        { name: 'status', label: 'Statuses', options: statusOptions },
      ]}
      columns={[
        {
          label: 'Account',
          render: (r) => (
            <div className="flex items-center gap-3">
              <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-semibold text-red-700">
                {`${r.first_name[0] ?? ''}${r.last_name[0] ?? ''}`.toUpperCase()}
              </div>
              <div className="min-w-0">
                <span className="block truncate font-medium">{r.full_name}</span>
                <span className="block truncate text-xs text-gray-500">{r.email}</span>
              </div>
            </div>
          ),
        },
        { label: 'Role', render: (r) => <Badge>{roleLabel(r.user_role)}</Badge> },
        { label: 'Status', render: (r) => <StatusBadge status={r.status} /> },
      ]}
      fields={[
        { name: 'first_name', label: 'First name', type: 'text' },
        { name: 'middle_name', label: 'Middle name', type: 'text', required: false },
        { name: 'last_name', label: 'Last name', type: 'text' },
        { name: 'suffix', label: 'Suffix', type: 'text', required: false, placeholder: 'Jr., III' },
        { name: 'sex', label: 'Sex', type: 'select', options: sexOptions },
        { name: 'birthday', label: 'Birthday', type: 'date' },
        { name: 'email', label: 'Email', type: 'email', full: true, placeholder: 'name@company.com' },
        {
          name: 'password',
          label: 'Password',
          type: 'password',
          required: 'create',
          full: true,
          // HR sets the first password when creating an account. Changing the password of an
          // existing account is for the admin only, so the field is hidden when editing.
          createOnly: true,
          placeholder: 'At least 8 characters',
        },
        { name: 'user_role', label: 'Role', type: 'select', options: roleOptions },
        { name: 'status', label: 'Status', type: 'select', options: statusOptions },
      ]}
    />
  );
}