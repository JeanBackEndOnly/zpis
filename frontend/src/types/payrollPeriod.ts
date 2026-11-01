import type { PaginatedResponse } from './api';

export type PeriodType = 'semi_monthly' | 'monthly' | 'weekly';

export interface PayrollPeriod {
  id: number;
  period_type: PeriodType;
  period_start: string;
  period_end: string;
  pay_date: string;
  status: string;
  total_employees: number | null;
  total_gross: string | null;
  total_deductions: string | null;
  total_net: string | null;
  total_employer_share: string | null;
  is_locked: boolean;
  can_edit: boolean;
  can_open: boolean;
  can_close: boolean;
}

export interface PeriodTypeOption {
  value: PeriodType;
  label: string;
}

export interface PeriodListData {
  periods: PaginatedResponse<PayrollPeriod>;
  years: number[];
  statuses: string[];
  types: PeriodTypeOption[];
}

export interface PeriodHistoryItem {
  id: number;
  action: string;
  actor: string;
  reason: string | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  created_at: string | null;
}

export interface PeriodDetail extends PayrollPeriod {
  history: PeriodHistoryItem[];
  types: PeriodTypeOption[];
}

export interface PeriodPayload {
  period_type: PeriodType;
  period_start: string;
  period_end: string;
  pay_date: string;
}

export interface GeneratePayload {
  year: number;
  period_type: PeriodType;
  pay_day_offset?: number;
}

export interface PeriodListParams {
  status?: string;
  year?: number | string;
  page?: number;
  per_page?: number;
}