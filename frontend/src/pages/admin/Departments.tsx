import Badge from '../../components/Badge/Badge';
import CrudPage, { type Option } from '../../components/admin/CrudPage';
import { departmentService } from '../../services/admin/departmentService';
import type { Department, DepartmentPayload } from '../../types/admin/organization';

const organizationOptions: Option[] = [
  { value: 'Zamboanga Puericulture Center', label: 'Zamboanga Puericulture Center' },
  {
    value: "Zamboanga Puericulture Maternity and Children's Hospital",
    label: "Zamboanga Puericulture Maternity and Children's Hospital",
  },
  { value: 'Zamboanga Puericulture School', label: 'Zamboanga Puericulture School' },
];

export default function Departments() {
  return (
    <CrudPage<Department, DepartmentPayload>
      title="Department"
      service={departmentService}
      rowLabel={(r) => r.department_name}
      removeLabel="Archive"
      removeNote="It is hidden from the lists but its records are kept. A department can only be archived when no unit sections, positions, or employees use it."
      columns={[
        { label: 'Code', render: (r) => <Badge>{r.department_code}</Badge> },
        { label: 'Name', render: (r) => <span className="font-medium">{r.department_name}</span> },
        {
          label: 'Organization',
          render: (r) => <span className="text-gray-600">{r.organization ?? '—'}</span>,
        },
        { label: 'Head', render: (r) => <span className="text-gray-600">{r.head_name ?? '—'}</span> },
      ]}
      fields={[
        { name: 'department_code', label: 'Department code', type: 'text' },
        { name: 'department_name', label: 'Department name', type: 'text' },
        {
          name: 'organization',
          label: 'Organization',
          type: 'select',
          options: organizationOptions,
          required: false,
        },
        {
          // Only employees of this department can be its head, so it is set when editing
          name: 'head_employee_id',
          label: 'Department head',
          type: 'employee',
          required: false,
          editOnly: true,
          employeeFilter: (e, { row }) => e.department_id === row?.id,
        },
      ]}
    />
  );
}