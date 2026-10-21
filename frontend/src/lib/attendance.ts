import type { AttendanceStatus } from '../types/attendance';

export const attendanceStatusLabels: Record<AttendanceStatus, string> = {
  present: 'Present',
  late: 'Late',
  leave: 'On leave',
  absent: 'Absent',
  undertime: 'Undertime',
};

export const attendanceStatusColors: Record<AttendanceStatus, string> = {
  present: 'bg-green-50 text-green-700 ring-green-600/20',
  late: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  leave: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  absent: 'bg-red-50 text-red-700 ring-red-600/20',
  undertime: 'bg-orange-50 text-orange-700 ring-orange-600/20',
};

// "08:02:11" -> "08:02 AM"
export function formatTime(value: string | null | undefined) {
  if (!value) return '—';
  const [h, m] = value.split(':').map(Number);
  if (Number.isNaN(h) || Number.isNaN(m)) return value;
  return `${String(h % 12 || 12).padStart(2, '0')}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
}

// 95 -> "1h 35m", 0 -> "—"
export function formatMinutes(total: number | null | undefined) {
  if (!total) return '—';
  const h = Math.floor(total / 60);
  const m = total % 60;
  return h ? `${h}h ${m}m` : `${m}m`;
}

// 210 -> "3.50" (decimal hours, the way payroll counts them)
export function formatHours(total: number | null | undefined) {
  return ((total ?? 0) / 60).toFixed(2);
}