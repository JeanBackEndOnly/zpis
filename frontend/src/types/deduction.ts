import type { PaginatedResponse } from './api';

export type DeductionStatus = 'active' | 'paused' | 'completed' | 'cancelled';

export interface Deduction {
  id: number;
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  type_name: string | null;
  is_loan: boolean;
  has_balance: boolean;
  total_amount: string | null;
  installments: number | null;
  installment_amount: string;
  next_installment: string;
  remaining_balance: string;
  status: DeductionStatus;
  reference_no: string | null;
  start_period: { id: number; start: string; end: string } | null;
  cancel_reason: string | null;
  can_edit: boolean;
  can_pause: boolean;
  can_resume: boolean;
  can_cancel: boolean;
}

export interface DeductionDetail extends Deduction {
  ledger: {
    id: number;
    period_start: string;
    period_end: string;
    amount: string;
    balance_after: string;
    reversed: boolean;
  }[];
  schedule: { no: number; amount: string; balance_after: string }[];
}

export interface DeductionOptions {
  types: { id: number; name: string; priority: number; is_loan: boolean; has_balance: boolean }[];
  periods: { id: number; start: string; end: string; status: string }[];
}

export interface DeductionListData {
  deductions: PaginatedResponse<Deduction>;
  options: DeductionOptions;
  statuses: DeductionStatus[];
}

export interface DeductionListParams {
  status?: string;
  search?: string;
  page?: number;
  per_page?: number;
}

export interface DeductionPayload {
  employee_id: number;
  deduction_type_id: number;
  start_period_id: number;
  reference_no?: string | null;
  total_amount?: string;
  installments?: number;
  monthly_amortization?: string;
}