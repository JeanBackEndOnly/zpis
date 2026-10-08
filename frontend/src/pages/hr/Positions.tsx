import ReadOnlyListPage from '../../components/hr/ReadOnlyListPage';
import { positionService } from '../../services/admin/positionService';
import type { Position } from '../../types/admin/organization';

export default function Positions() {
  return (
    <ReadOnlyListPage<Position>
      title="Position"
      plural="Positions"
      description="Used for dropdowns across the HR system."
      service={positionService}
      departmentFilter
      columns={[
        { label: 'Title', render: (r) => <span className="font-medium">{r.position_title}</span> },
        { label: 'Department', render: (r) => <span className="text-gray-600">{r.department?.department_name ?? '—'}</span> },
      ]}
    />
  );
}