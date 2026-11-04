import type { PaginatedResponse } from './api';

// One row of GET /payroll/activity-log (payroll step P12)
export interface ActivityLogRow {
  id: number;
  module: string;
  action: string;
  actor_name: string;
  actor_role: string | null;
  subject_type: string | null; // "Payroll period", "Payslip", "Deduction", ...
  subject_id: number | null;
  subject_name: string | null;
  old_values: Record<string, unknown>;
  new_values: Record<string, unknown>;
  reason: string | null;
  is_override: boolean;
  ip_address: string | null;
  created_at: string;
}

export interface ActivityLogPeriodOption {
  id: number;
  period_start: string;
  period_end: string;
  status: string;
}

export interface ActivityLogUserOption {
  id: number;
  name: string;
  role: string | null;
}

export interface ActivityLogFilterOptions {
  periods: ActivityLogPeriodOption[];
  actions: string[];
  users: ActivityLogUserOption[];
}

export interface ActivityLogParams {
  page?: number;
  search?: string;
  period_id?: number;
  employee_id?: number;
  user_id?: number;
  action?: string;
  override?: 1;
  date_from?: string;
  date_to?: string;
}

export type ActivityLogData = PaginatedResponse<ActivityLogRow>;