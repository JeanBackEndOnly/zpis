// Payroll Run workspace (step P6) and Payroll Approvals (step A4)

export type FlagSeverity = 'error' | 'warning' | 'info';

export interface RunFlag {
  code: string;
  severity: FlagSeverity;
  message: string;
}

export interface RunPeriodInfo {
  id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  period_type: string;
  status: string;
  submitted_at: string | null;
  rejection_remark: string | null;
  can_compute: boolean;
  can_submit: boolean;
}

export interface RunProgress {
  status: 'queued' | 'running' | 'done' | 'failed';
  total: number;
  done: number;
  computed: number;
  percent: number;
  message: string;
}

export interface RunTotals {
  employees: number;
  gross: string;
  deductions: string;
  net: string;
}

export interface RunDifference {
  amount: string;
  percent: number | null;
}

export interface RunComparison {
  previous_period: { id: number; period_start: string; period_end: string; status: string };
  previous: RunTotals;
  difference: {
    employees: number;
    gross: RunDifference;
    deductions: RunDifference;
    net: RunDifference;
  };
}

export interface RunRow {
  id: number;
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  department: string | null;
  unit_section: string | null;
  salary_type: string;
  status: string;
  held: boolean;
  hold_reason: string | null;
  basic_pay: string;
  overtime_pay: string;
  gross_pay: string;
  total_deductions: string;
  net_pay: string;
  carried_over_deduction: string;
  previous_gross: string | null;
  previous_net: string | null;
  change_pct: number | null;
  computed_at: string | null;
  flags: RunFlag[];
  flag_count: number;
  has_errors: boolean;
}

export interface RunNotComputed {
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  reason: string;
}

export interface RunOverview {
  period: RunPeriodInfo;
  progress: RunProgress | null;
  summary: { computed: number; held: number; with_flags: number; with_errors: number };
  totals: RunTotals;
  comparison: RunComparison | null;
  rows: { data: RunRow[]; page: number; per_page: number; total: number };
  not_computed: RunNotComputed[];
}

export interface RunParams {
  employee?: string;
  status?: 'held' | 'active';
  flagged?: 1;
  page?: number;
  per_page?: number;
}

export interface RunLine {
  id: number;
  line_type: string;
  code: string;
  description: string;
  quantity: string | null;
  rate: string | null;
  amount: string;
  taxable: boolean;
  meta: unknown;
}

export interface RunBreakdown {
  summary: RunRow;
  position: string | null;
  earnings: RunLine[];
  deductions: RunLine[];
  employer: RunLine[];
  totals: {
    total_earnings: string;
    total_deductions: string;
    net_pay: string;
    carried_over: string;
  };
  used: {
    rates: unknown;
    salary: unknown;
    attendance: Record<string, unknown> | null;
    overtime_minutes: unknown;
    settings: unknown;
  };
  period: { id: number; period_start: string; period_end: string; status: string };
}

export interface HoldResult {
  id: number;
  held: boolean;
  hold_reason: string | null;
}

// Admin: Payroll Approvals
export type ApprovalScope = 'waiting' | 'released' | 'all';

export interface ApprovalSummary {
  id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  period_type: string;
  status: string;
  total_employees: number | null;
  total_gross: string;
  total_deductions: string;
  total_net: string;
  prepared_by: string | null;
  submitted_by: string | null;
  submitted_at: string | null;
  approved_by: string | null;
  approved_at: string | null;
  approval_remark: string | null;
  rejection_remark: string | null;
  released_by: string | null;
  released_at: string | null;
  reopened_by: string | null;
  reopened_at: string | null;
  reopen_reason: string | null;
  can: { approve: boolean; reject: boolean; release: boolean; reopen: boolean };
  blocked_reason: string | null;
}

export interface ApprovalDetail {
  approval: ApprovalSummary;
  run: RunOverview;
}