import { attendanceStatusColors, attendanceStatusLabels } from '../../../lib/attendance';
import type { AttendanceStatus } from '../../../types/attendance';

export default function AttendanceStatusBadge({ status }: { status: AttendanceStatus | null }) {
  if (!status) return <span className="text-gray-400">No record</span>;

  return (
    <span
      className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${attendanceStatusColors[status]}`}
    >
      <span className="h-1.5 w-1.5 rounded-full bg-current" />
      {attendanceStatusLabels[status]}
    </span>
  );
}