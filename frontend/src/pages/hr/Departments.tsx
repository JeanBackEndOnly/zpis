import Badge from '../../components/Badge/Badge';
import ReadOnlyListPage from '../../components/hr/ReadOnlyListPage';
import { departmentService } from '../../services/admin/departmentService';
import type { Department } from '../../types/admin/organization';

const organizationFilter = {
  name: 'organization',
  label: 'Organizations',
  options: [
    { value: 'Zamboanga Puericulture Center', label: 'Zamboanga Puericulture Center' },
    {
      value: "Zamboanga Puericulture Maternity and Children's Hospital",
      label: "Zamboanga Puericulture Maternity and Children's Hospital",
    },
    { value: 'Zamboanga Puericulture School', label: 'Zamboanga Puericulture School' },
  ],
};

export default function Departments() {
  return (
    <ReadOnlyListPage<Department>
      title="Department"
      plural="Departments"
      description="Used for dropdowns across the HR system."
      service={departmentService}
      filters={[organizationFilter]}
      columns={[
        { label: 'Code', render: (r) => <Badge>{r.department_code}</Badge> },
        { label: 'Name', render: (r) => <span className="font-medium">{r.department_name}</span> },
        { label: 'Organization', render: (r) => <span className="text-gray-600">{r.organization ?? '—'}</span> },
        { label: 'Head', render: (r) => <span className="text-gray-600">{r.head_name ?? '—'}</span> },
      ]}
    />
  );
}