import Badge from '../../components/Badge/Badge';
import CrudPage from '../../components/admin/CrudPage';
import { unitSectionService } from '../../services/admin/unitSectionService';
import type { UnitSection, UnitSectionPayload } from '../../types/admin/organization';

export default function UnitSections() {
  return (
    <CrudPage<UnitSection, UnitSectionPayload>
      title="Unit section"
      service={unitSectionService}
      rowLabel={(r) => r.unit_section_name}
      removeLabel="Archive"
      removeNote="It is hidden from the lists but its records are kept. A unit section can only be archived when no employees are assigned to it."
      columns={[
        { label: 'Code', render: (r) => <Badge>{r.unit_section_code}</Badge> },
        { label: 'Name', render: (r) => <span className="font-medium">{r.unit_section_name}</span> },
        { label: 'Department', render: (r) => <span className="text-gray-600">{r.department?.department_name ?? '—'}</span> },
        { label: 'Head', render: (r) => <span className="text-gray-600">{r.head_name ?? '—'}</span> },
      ]}
      fields={[
        { name: 'department_id', label: 'Department', type: 'department' },
        { name: 'unit_section_code', label: 'Unit section code', type: 'text' },
        { name: 'unit_section_name', label: 'Unit section name', type: 'text' },
        {
          // The head must work in the selected department
          name: 'head_employee_id',
          label: 'Unit section head',
          type: 'employee',
          required: false,
          employeeFilter: (e, { form }) => String(e.department_id) === form.department_id,
        },
      ]}
    />
  );
}