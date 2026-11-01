import type { PaginatedResponse } from './api';

export type AdjustmentKind = 'earning' | 'deduction';
export type AdjustmentStatus = 'active' | 'cancelled' | 'reversed';

export interface Adjustment {
  id: number;
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  period: { id: number; start: string; end: string; status: string };
  kind: AdjustmentKind;
  type_name: string | null;
  amount: string;
  reason: string;
  status: AdjustmentStatus;
  is_reversal: boolean;
  created_by: string | null;
  created_at: string | null;
  can_edit: boolean;
  can_cancel: boolean;
  can_reverse: boolean;
}

export interface AdjustmentPeriodOption {
  id: number;
  start: string;
  end: string;
  status: string;
  editable: boolean;
}

export interface AdjustmentOptions {
  periods: AdjustmentPeriodOption[];
  earning_types: { id: number; name: string; taxable: boolean; recurring: boolean }[];
  deduction_types: { id: number; name: string }[];
  kinds: AdjustmentKind[];
}

export interface AdjustmentListData {
  adjustments: PaginatedResponse<Adjustment>;
  options: AdjustmentOptions;
}

export interface AdjustmentListParams {
  period_id?: number | string;
  status?: string;
  kind?: string;
  search?: string;
  page?: number;
  per_page?: number;
}

export interface AdjustmentPayload {
  employee_id: number;
  payroll_period_id: number;
  kind: AdjustmentKind;
  earning_type_id?: number | null;
  deduction_type_id?: number | null;
  amount: string;
  reason: string;
}