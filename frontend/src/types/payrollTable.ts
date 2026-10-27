// The five payroll tables, by the name used in the URL
export type PayrollTableName =
  | 'contribution-tables'
  | 'tax-tables'
  | 'rate-tables'
  | 'deduction-types'
  | 'earning-types';

export type PayrollTableRowStatus = 'current' | 'upcoming' | 'retired';

// One row of GET /admin/payroll-tables/{table}: the fields of that table + id, status and frozen
export interface PayrollTableRow {
  id: number;
  status: PayrollTableRowStatus;
  frozen: boolean; // used by an approved payroll period: it can only be retired
  [field: string]: unknown;
}

export interface PayrollTableOption {
  value: string;
  label: string;
}

export interface PayrollTableOptions {
  agencies: PayrollTableOption[];
  period_types: PayrollTableOption[];
  day_types: PayrollTableOption[];
  components: PayrollTableOption[];
}

export interface PayrollTableData {
  today: string;
  locked_until: string | null; // end of the last approved period
  rows: PayrollTableRow[];
  options: PayrollTableOptions;
}

export interface PayrollTableListParams {
  status?: 'active' | 'retired' | 'all';
  agency?: string;
  period_type?: string;
  day_type?: string;
  component?: string;
}

// Body of POST and PUT: the fields of the table
export type PayrollTablePayload = Record<string, string | number | boolean | null>;

export interface PayrollTableWarning {
  table: PayrollTableName;
  message: string;
}

// GET /admin/payroll-tables/coverage
export interface PayrollTableCoverage {
  period: string | null; // "Nov 1 - Nov 15, 2026"
  from: string;
  to: string;
  warnings: PayrollTableWarning[];
}