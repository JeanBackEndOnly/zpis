import type { PaginatedResponse } from './api';

export type PayFrequency = 'semi_monthly' | 'monthly' | 'weekly';
export type PaymentMethod = 'cash' | 'bank';
export type TaxSetting = 'withholding' | 'exempt';
export type SalaryType = 'Monthly' | 'Hour' | 'Daily' | 'Commission';
export type ProfileStatus = 'complete' | 'incomplete';

export interface Option<T extends string = string> {
  value: T;
  label: string;
}

export interface PayProfileOptions {
  pay_frequencies: Option<PayFrequency>[];
  payment_methods: Option<PaymentMethod>[];
  tax_settings: Option<TaxSetting>[];
}

export interface PayProfileDepartment {
  id: number;
  department_name: string;
}

// One row of GET /payroll/pay-profiles
export interface PayProfileRow {
  employee_id: number;
  employment_id: string;
  first_name: string;
  last_name: string;
  full_name: string;
  account_status: string | null;
  employment_status: string;
  department: string | null;
  unit_section: string | null;
  position: string | null;
  pay_frequency: PayFrequency;
  payment_method: PaymentMethod;
  tax_setting: TaxSetting;
  separation_date: string | null;
  salary_type: SalaryType | null;
  basic_salary: string | null;
  daily_rate: string | null;
  hourly_rate: string | null;
  rate_effective: string | null;
  status: ProfileStatus;
  issues: string[];
}

export interface PayProfileSummary {
  total: number;
  complete: number;
  incomplete: number;
}

export interface PayProfileListData {
  as_of: string;
  summary: PayProfileSummary;
  profiles: PaginatedResponse<PayProfileRow>;
  departments: PayProfileDepartment[];
  options: PayProfileOptions;
}

export interface PayProfileListParams {
  search?: string;
  department_id?: string;
  status?: ProfileStatus | '';
  payment_method?: PaymentMethod | '';
  page?: number;
  per_page?: number;
}

export interface PayProfileEmployee {
  employee_id: number;
  employment_id: string;
  full_name: string;
  account_status: string | null;
  employment_status: string;
  date_hired: string;
  department: string | null;
  unit_section: string | null;
  position: string | null;
  // Only the last four characters are sent
  sss_no: string | null;
  philhealth_no: string | null;
  pagibig_no: string | null;
  tin_no: string | null;
}

export interface PayProfile {
  is_saved: boolean;
  pay_frequency: PayFrequency;
  payment_method: PaymentMethod;
  bank_name: string | null;
  account_number: string | null; // masked
  has_account_number: boolean;
  tax_setting: TaxSetting;
  sss_applicable: boolean;
  philhealth_applicable: boolean;
  pagibig_applicable: boolean;
  separation_date: string | null;
  updated_by: string | null;
  updated_at: string | null;
}

export interface PayRate {
  salary_type: SalaryType;
  basic_salary: string;
  date_effective: string;
  daily_rate: string | null;
  hourly_rate: string | null;
}

export interface SalaryHistoryRow {
  id: number;
  salary_type: SalaryType;
  basic_salary: string;
  date_effective: string;
  status: 'current' | 'upcoming' | 'past';
  daily_rate: string | null;
  hourly_rate: string | null;
}

export interface CompletenessIssue {
  code: string;
  message: string;
}

// GET and PUT /payroll/pay-profiles/{employee}
export interface PayProfileDetail {
  as_of: string;
  employee: PayProfileEmployee;
  profile: PayProfile;
  rate: PayRate | null;
  rates_basis: { working_days_divisor: string; hours_per_day: string };
  salary_history: SalaryHistoryRow[];
  completeness: { status: ProfileStatus; issues: CompletenessIssue[] };
  can_change_salary: boolean;
  salary_note: string;
  options: PayProfileOptions;
}

// Body of PUT /payroll/pay-profiles/{employee}. Leave account_number empty to keep the saved one.
export interface PayProfilePayload {
  pay_frequency: PayFrequency;
  payment_method: PaymentMethod;
  bank_name: string | null;
  account_number: string | null;
  tax_setting: TaxSetting;
  sss_applicable: boolean;
  philhealth_applicable: boolean;
  pagibig_applicable: boolean;
  separation_date: string | null;
}