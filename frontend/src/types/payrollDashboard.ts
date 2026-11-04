// GET /payroll/dashboard (payroll step P11)

export interface DashboardPeriodOption {
  id: number;
  period_start: string;
  period_end: string;
  status: string;
}

export interface DashboardPeriod {
  id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  period_type: string;
  status: string;
  submitted_at: string | null;
  approved_at: string | null;
  released_at: string | null;
  rejection_remark: string | null;
}

export interface DashboardHeadcount {
  expected: number;
  computed: number;
  held: number;
  paid: number;
  not_computed: number;
}

export interface DashboardTotals {
  gross: string;
  deductions: string;
  net: string;
  employer_share: string;
}

export interface DashboardBlocker {
  code: string;
  severity: 'blocking' | 'warning';
  count: number;
  sample: string;
}

export interface DashboardBlockedEmployee {
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  blocking: number;
  warnings: number;
  messages: string[];
}

export interface DashboardReadiness {
  ready: boolean;
  employees_checked: number;
  blocking: number;
  warnings: number;
  blockers: DashboardBlocker[];
  employees: DashboardBlockedEmployee[];
}

export interface DashboardProgress {
  status: 'queued' | 'running' | 'done' | 'failed';
  total: number;
  done: number;
  computed: number;
  percent: number;
  message: string;
}

export interface DashboardRun {
  id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  status: string;
  total_employees: number | null;
  total_gross: string;
  total_deductions: string;
  total_net: string;
  submitted_by: string | null;
  approved_by: string | null;
  released_by: string | null;
}

export interface PayrollDashboardData {
  period: DashboardPeriod | null;
  headcount: DashboardHeadcount | null;
  totals: DashboardTotals | null;
  readiness: DashboardReadiness | null;
  attendance_processed: number;
  progress: DashboardProgress | null;
  periods: DashboardPeriodOption[];
  recent_runs: DashboardRun[];
}