import type {
  Agency,
  ColumnType,
  PaymentMethod,
  RegisterGroupBy,
  ReportColumn,
  ReportKey,
  ReportRow,
} from '../types/payrollReport';

export const groupByLabels: Record<RegisterGroupBy, string> = {
  employee: 'Employee',
  department: 'Department',
  unit_section: 'Unit / section',
};

export const agencyLabels: Record<Agency, string> = {
  sss: 'SSS',
  philhealth: 'PhilHealth',
  pagibig: 'Pag-IBIG',
  tax: 'Withholding tax',
};

export const methodLabels: Record<PaymentMethod, string> = {
  cash: 'Cash',
  bank: 'Bank transfer',
};

export const reconciliationFields = {
  gross: 'Gross pay',
  deductions: 'Total deductions',
  net: 'Net pay',
} as const;

const money = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function formatMoney(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return '';
  return money.format(Number(value));
}

export function formatValue(type: ColumnType, value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return '';
  switch (type) {
    case 'money':
      return formatMoney(value);
    case 'hours':
    case 'decimal':
      return Number(value).toFixed(2);
    case 'number':
      return String(Math.trunc(Number(value)));
    default:
      return String(value);
  }
}

export function formatCell(column: ReportColumn, row: ReportRow): string {
  return formatValue(column.type, row[column.key]);
}

export function isNumeric(type: ColumnType): boolean {
  return type !== 'text';
}

// Which extra filters each report uses
export const reportUses: Record<
  ReportKey,
  { period: boolean; groupBy?: boolean; agency?: boolean; method?: boolean; employee?: boolean; scope: boolean }
> = {
  register: { period: true, groupBy: true, scope: true },
  contributions: { period: true, agency: true, scope: true },
  deductions: { period: true, scope: true },
  overtime: { period: true, scope: true },
  'attendance-deductions': { period: true, scope: true },
  'release-list': { period: true, method: true, scope: true },
  history: { period: false, employee: true, scope: false },
};

// Reads the message of a failed file download (the error body arrives as a Blob)
export async function blobErrorMessage(data: unknown, fallback: string): Promise<string> {
  if (data instanceof Blob) {
    try {
      const body = JSON.parse(await data.text()) as { message?: string };
      return body.message ?? fallback;
    } catch {
      return fallback;
    }
  }
  return fallback;
}