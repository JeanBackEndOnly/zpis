import type { PayFrequency, PaymentMethod, SalaryType, TaxSetting } from '../types/payProfile';

export const frequencyLabels: Record<PayFrequency, string> = {
  semi_monthly: 'Semi-monthly',
  monthly: 'Monthly',
  weekly: 'Weekly',
};

export const methodLabels: Record<PaymentMethod, string> = {
  cash: 'Cash',
  bank: 'Bank transfer',
};

export const taxLabels: Record<TaxSetting, string> = {
  withholding: 'Withholding tax applies',
  exempt: 'Exempt from withholding tax',
};

export const salaryTypeLabels: Record<SalaryType, string> = {
  Monthly: 'Monthly',
  Daily: 'Daily',
  Hour: 'Hourly',
  Commission: 'Commission',
};

// "25000.5" -> "₱25,000.50". A missing amount shows a dash.
export function peso(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—';
  return `₱${Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

// "2026-06-15" -> "Jun 15, 2026"
export function formatDay(value: string | null | undefined): string {
  if (!value) return '—';
  return new Date(`${value}T00:00:00`).toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
}