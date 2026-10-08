import Badge from '../../components/Badge/Badge';
import ReadOnlyListPage from '../../components/hr/ReadOnlyListPage';
import { unitSectionService } from '../../services/admin/unitSectionService';
import type { UnitSection } from '../../types/admin/organization';

export default function UnitSections() {
  return (
    <ReadOnlyListPage<UnitSection>
      title="Unit section"
      plural="Unit sections"
      description="Used for dropdowns across the HR system."
      service={unitSectionService}
      departmentFilter
      columns={[
        { label: 'Code', render: (r) => <Badge>{r.unit_section_code}</Badge> },
        { label: 'Name', render: (r) => <span className="font-medium">{r.unit_section_name}</span> },
        { label: 'Department', render: (r) => <span className="text-gray-600">{r.department?.department_name ?? '—'}</span> },
        { label: 'Head', render: (r) => <span className="text-gray-600">{r.head_name ?? '—'}</span> },
      ]}
    />
  );
}