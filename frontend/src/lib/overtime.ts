import type { OvertimeStatus } from '../types/overtime';
import { formatMinutes } from './attendance';

export const overtimeStatusLabels: Record<OvertimeStatus, string> = {
  pending: 'Pending',
  approved: 'Approved',
  disapproved: 'Disapproved',
  cancelled: 'Cancelled',
};

// 2.5 -> "2h 30m"
export const formatHours = (hours: number) => formatMinutes(Math.round(hours * 60));

// Hours between two "HH:mm" times. An end time that is not later than the start time
// means the overtime goes past midnight. The server calculates the real value;
// this is only the preview shown in the form.
export function previewHours(start: string, end: string): number | null {
  if (!start || !end || start === end) return null;
  const [sh, sm] = start.split(':').map(Number);
  const [eh, em] = end.split(':').map(Number);
  let minutes = eh * 60 + em - (sh * 60 + sm);
  if (minutes <= 0) minutes += 24 * 60;
  return minutes / 60;
}