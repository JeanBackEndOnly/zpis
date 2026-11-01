import type { PeriodType } from '../types/payrollPeriod';

export const periodTypeLabels: Record<PeriodType, string> = {
  semi_monthly: 'Semi-monthly',
  monthly: 'Monthly',
  weekly: 'Weekly',
};

export const statusTones: Record<string, string> = {
  Draft: 'bg-gray-100 text-gray-700 ring-gray-500/20',
  Open: 'bg-blue-50 text-blue-700 ring-blue-600/20',
  Computed: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
  'Under Review': 'bg-amber-50 text-amber-700 ring-amber-600/20',
  Approved: 'bg-green-50 text-green-700 ring-green-600/20',
  Released: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
  Closed: 'bg-gray-200 text-gray-600 ring-gray-500/20',
};

export const auditLabels: Record<string, string> = {
  period_created: 'Created',
  period_updated: 'Dates changed',
  period_opened: 'Opened',
  period_closed: 'Closed',
};

export function formatDate(value: string): string {
  return new Date(`${value}T00:00:00`).toLocaleDateString('en-PH', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
}

export function formatRange(start: string, end: string): string {
  return `${formatDate(start)} to ${formatDate(end)}`;
}