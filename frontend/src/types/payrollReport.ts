export type ReportKey =
  | 'register'
  | 'contributions'
  | 'deductions'
  | 'overtime'
  | 'attendance-deductions'
  | 'release-list'
  | 'history';

export type ReportFormat = 'pdf' | 'xlsx' | 'csv';

export type ColumnType = 'text' | 'money' | 'number' | 'hours' | 'decimal';

export interface ReportColumn {
  key: string;
  label: string;
  type: ColumnType;
  sum: boolean;
}

export type ReportRow = Record<string, string | number | null>;

export interface ReportSummaryLine {
  label: string;
  count: number;
  amount: string;
}

export interface ReconciliationMismatch {
  employment_id: string | null;
  name: string;
  field: 'gross' | 'deductions' | 'net';
  register: string;
  payslip: string;
}

export interface ReportTotalsSet {
  gross: string;
  deductions: string;
  net: string;
}

export interface ReportReconciliation {
  employees: number;
  compared: number;
  missing_payslips: number;
  mismatch_count: number;
  register: ReportTotalsSet;
  payslips: ReportTotalsSet;
  mismatches: ReconciliationMismatch[];
  matches: boolean;
}

export interface ReportData {
  report: ReportKey;
  title: string;
  subtitle: string;
  columns: ReportColumn[];
  rows: ReportRow[];
  totals: Record<string, string | number>;
  summary: ReportSummaryLine[] | null;
  reconciliation: ReportReconciliation | null;
  generated_at: string;
}

export interface ReportInfo {
  key: ReportKey;
  title: string;
  description: string;
}

export interface ReportPeriodOption {
  id: number;
  period_start: string;
  period_end: string;
  pay_date: string | null;
  status: string;
}

export interface ReportDepartmentOption {
  id: number;
  department_name: string;
}

export interface ReportUnitOption {
  id: number;
  department_id: number | null;
  unit_section_name: string;
}

export interface ReportOptions {
  reports: ReportInfo[];
  periods: ReportPeriodOption[];
  departments: ReportDepartmentOption[];
  unit_sections: ReportUnitOption[];
}

export type RegisterGroupBy = 'employee' | 'department' | 'unit_section';
export type Agency = 'sss' | 'philhealth' | 'pagibig' | 'tax';
export type PaymentMethod = 'cash' | 'bank';

export interface ReportParams {
  period_id?: number;
  employee_id?: number;
  department_id?: number;
  unit_section_id?: number;
  group_by?: RegisterGroupBy;
  agency?: Agency;
  payment_method?: PaymentMethod;
  year?: number;
}