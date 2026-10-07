import { overtimeStatusLabels } from '../../lib/overtime';
import type { OvertimeStatus } from '../../types/overtime';

const colors: Record<OvertimeStatus, string> = {
  pending: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  approved: 'bg-green-50 text-green-700 ring-green-600/20',
  disapproved: 'bg-red-50 text-red-700 ring-red-600/20',
  cancelled: 'bg-gray-100 text-gray-600 ring-gray-500/20',
};

export default function OvertimeStatusBadge({ status }: { status: OvertimeStatus }) {
  return (
    <span
      className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${colors[status]}`}
    >
      <span className="h-1.5 w-1.5 rounded-full bg-current" />
      {overtimeStatusLabels[status]}
    </span>
  );
}