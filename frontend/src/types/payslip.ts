import type { ApiResponse, PaginatedResponse } from './api';

// Payslip page (payroll step E1). The same shapes serve every role.

export interface PayslipRow {
  id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  gross: string | null;
  net: string | null;
  released_at: string | null;
  first_viewed_at: string | null;
  is_new: boolean;
  reissue_count: number;
}

export interface PayslipListData {
  years: number[];
  payslips: PayslipRow[];
}

export interface PayslipLine {
  code: string;
  description: string;
  quantity: string | null;
  rate: string | null;
  amount: string;
}

export interface PayslipTracking {
  description: string;
  reference_no: string | null;
  due: string;
  deducted: string;
  unpaid: string;
  balance_before: string;
  balance_after: string;
  installments_left: number | null;
}

export interface PayslipContent {
  draft: boolean;
  company: string;
  employee: {
    id: number;
    employment_id: string | null;
    name: string;
    department: string | null;
    unit_section: string | null;
    position: string | null;
  };
  period: { id: number; start: string; end: string; pay_date: string | null };
  pay: {
    salary_type: string | null;
    basic_salary: string | null;
    daily_rate: string | null;
    hourly_rate: string | null;
  };
  attendance: {
    days_worked: number;
    hours_worked: number;
    absent_days: number;
    late_minutes: number;
    undertime_minutes: number;
    paid_leave_days: number;
    unpaid_leave_days: number;
    holiday_days: number;
    night_hours: number;
    overtime_hours: number;
  };
  earnings: PayslipLine[];
  deductions: PayslipLine[];
  totals: { gross: string; total_deductions: string; net: string; carried_over: string };
  tracking: PayslipTracking[];
  ytd: {
    gross: string;
    total_deductions: string;
    net: string;
    sss: string;
    philhealth: string;
    pagibig: string;
    tax: string;
  };
  generated_at: string;
}

export interface PayslipDetail {
  id: number;
  released_at: string | null;
  first_viewed_at: string | null;
  data: PayslipContent;
}

export interface PayslipListParams {
  year?: number;
  month?: number;
}

// All Payslips for HR (step H2), Admin (step A6) and Payroll (step P9). One set of shapes for the three screens.
export type PayslipState = 'released' | 'draft';

export interface AllPayslipRow {
  id: number;
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  department: string | null;
  period_id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  gross: string | null;
  net: string | null;
  state: PayslipState;
  released_at: string | null;
  reissue_count: number;
}

export interface AllPayslipOptions {
  // can_generate: only sent as true to Payroll, for a period whose run is computed (draft payslips can be made)
  periods: { id: number; period_start: string; period_end: string; status: string; can_generate?: boolean }[];
  departments: { id: number; department_name: string }[];
}

export interface AllPayslipParams {
  search?: string;
  department_id?: number;
  period_id?: number;
  state?: PayslipState;
  page?: number;
  per_page?: number;
}

export interface AllPayslipDetail extends PayslipDetail {
  state: PayslipState;
}

export interface GeneratePayslipsResult {
  generated: number;
  skipped: Record<string, string>;
}

// What a service must offer to the shared All Payslips page.
// generate and reprint exist only for Payroll (step P9); HR and Admin never get them.
export interface AllPayslipsApi {
  options: () => Promise<ApiResponse<AllPayslipOptions>>;
  list: (params?: AllPayslipParams) => Promise<ApiResponse<PaginatedResponse<AllPayslipRow>>>;
  show: (id: number) => Promise<ApiResponse<AllPayslipDetail>>;
  pdf: (id: number, download?: boolean) => Promise<Blob>;
  generate?: (periodId: number) => Promise<ApiResponse<GeneratePayslipsResult>>;
  reprint?: (id: number) => Promise<Blob>;
}