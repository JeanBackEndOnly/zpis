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