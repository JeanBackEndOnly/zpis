import type { ReactNode } from 'react';
import type { PayrollTableName, PayrollTableOptions, PayrollTableRow } from '../../types/payrollTable';

// What one tab of the Payroll Tables page shows and asks for.

export type FieldType = 'text' | 'number' | 'select' | 'date' | 'checkbox';

export interface Field {
  name: string;
  label: string;
  type: FieldType;
  optionsKey?: keyof PayrollTableOptions; // choices come from the server
  options?: { value: string; label: string }[]; // fixed choices
  defaultValue?: string | boolean;
  hint?: string;
  step?: string;
  required?: boolean;
}

export interface Column {
  header: string;
  render: (row: PayrollTableRow, options: PayrollTableOptions) => ReactNode;
}

export interface TabConfig {
  key: string;
  label: string;
  table: PayrollTableName;
  blurb: string;
  fixed?: Record<string, string>; // fields set by the tab itself (for example the agency)
  filterPeriodType?: boolean;
  fields: Field[];
  columns: Column[];
}

/* ------------------------------------------------------------------ */
/* Formatting                                                          */
/* ------------------------------------------------------------------ */

export const formatDate = (value: unknown) =>
  value
    ? new Date(`${String(value)}T00:00:00`).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
      })
    : '—';

const peso = (value: unknown) =>
  value === null || value === undefined || value === ''
    ? '—'
    : `₱${Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const plain = (value: unknown) => (value === null || value === undefined || value === '' ? '—' : String(value));

const yesNo = (value: unknown) => (value ? 'Yes' : 'No');

const labelOf = (list: { value: string; label: string }[], value: unknown) =>
  list.find((o) => o.value === String(value))?.label ?? plain(value);

// "₱5,000.00 up to ₱5,250.00" (the top is not included) or "₱100,000.00 and above"
const bracket = (row: PayrollTableRow) =>
  row.bracket_max === null || row.bracket_max === undefined
    ? `${peso(row.bracket_min)} and above`
    : `${peso(row.bracket_min)} up to ${peso(row.bracket_max)}`;

const validity = (row: PayrollTableRow) =>
  `${formatDate(row.effective_from)} to ${row.effective_to ? formatDate(row.effective_to) : 'no end'}`;

const share = (row: PayrollTableRow, value: unknown) =>
  row.calc_type === 'rate' ? `${Number(value)}%` : peso(value);

/* ------------------------------------------------------------------ */
/* Fields shared by several tabs                                       */
/* ------------------------------------------------------------------ */

const today = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const dateFields: Field[] = [
  {
    name: 'effective_from',
    label: 'Effective from',
    type: 'date',
    required: true,
    defaultValue: today(),
    hint: 'The first day this row is used.',
  },
  {
    name: 'effective_to',
    label: 'Effective until',
    type: 'date',
    hint: 'Leave empty while it is still in force.',
  },
];

const bracketFields: Field[] = [
  {
    name: 'bracket_min',
    label: 'From (included)',
    type: 'number',
    step: '0.01',
    required: true,
    defaultValue: '0',
  },
  {
    name: 'bracket_max',
    label: 'Up to (not included)',
    type: 'number',
    step: '0.01',
    hint: 'Leave empty for no upper limit.',
  },
];

const contributionTab = (key: string, label: string, agency: string, blurb: string): TabConfig => ({
  key,
  label,
  table: 'contribution-tables',
  blurb,
  fixed: { agency },
  fields: [
    ...bracketFields,
    {
      name: 'calc_type',
      label: 'Shares are',
      type: 'select',
      options: [
        { value: 'fixed', label: 'Fixed peso amounts' },
        { value: 'rate', label: 'A percent of the salary' },
      ],
      defaultValue: 'fixed',
      required: true,
    },
    {
      name: 'employee_share',
      label: 'Employee share',
      type: 'number',
      step: '0.0001',
      required: true,
      defaultValue: '0',
      hint: 'Pesos, or percent when the shares are a percent.',
    },
    {
      name: 'employer_share',
      label: 'Employer share',
      type: 'number',
      step: '0.0001',
      required: true,
      defaultValue: '0',
    },
    ...dateFields,
  ],
  columns: [
    { header: 'Salary bracket', render: bracket },
    { header: 'Employee', render: (r) => share(r, r.employee_share) },
    { header: 'Employer', render: (r) => share(r, r.employer_share) },
    { header: 'Valid', render: validity },
  ],
});

/* ------------------------------------------------------------------ */
/* The tabs                                                            */
/* ------------------------------------------------------------------ */

export const tabs: TabConfig[] = [
  contributionTab(
    'sss',
    'SSS',
    'sss',
    'SSS contribution brackets. Enter the schedule that is in force; add a new row with a new effective date when SSS changes it.',
  ),
  contributionTab(
    'philhealth',
    'PhilHealth',
    'philhealth',
    'PhilHealth premium. A rate bracket takes a percent of the salary; use fixed brackets for the minimum and the maximum premium.',
  ),
  contributionTab(
    'pagibig',
    'Pag-IBIG',
    'pagibig',
    'Pag-IBIG contribution. Use a rate bracket up to the maximum fund salary, then a fixed bracket above it.',
  ),
  {
    key: 'tax',
    label: 'Withholding tax',
    table: 'tax-tables',
    blurb:
      'Tax = base tax + the rate on the part of the taxable income that is over the bracket start. Enter the table that is in force for each period type.',
    filterPeriodType: true,
    fields: [
      { name: 'period_type', label: 'Period type', type: 'select', optionsKey: 'period_types', required: true },
      ...bracketFields,
      { name: 'base_tax', label: 'Base tax (₱)', type: 'number', step: '0.01', required: true, defaultValue: '0' },
      {
        name: 'rate_on_excess',
        label: 'Rate on the excess (%)',
        type: 'number',
        step: '0.0001',
        required: true,
        defaultValue: '0',
      },
      ...dateFields,
    ],
    columns: [
      { header: 'Period', render: (r, o) => labelOf(o.period_types, r.period_type) },
      { header: 'Taxable income', render: bracket },
      { header: 'Base tax', render: (r) => peso(r.base_tax) },
      { header: 'Rate on excess', render: (r) => `${Number(r.rate_on_excess)}%` },
      { header: 'Valid', render: validity },
    ],
  },
  {
    key: 'rates',
    label: 'Pay multipliers',
    table: 'rate-tables',
    blurb:
      'Multipliers of the hourly rate by day type: 1.30 means 130%. "Day not worked" is what is paid when the day is not worked (regular holiday: 1.00). Night differential is an extra, for example 0.10 for 10%.',
    fields: [
      { name: 'day_type', label: 'Day type', type: 'select', optionsKey: 'day_types', required: true },
      { name: 'component', label: 'Applies to', type: 'select', optionsKey: 'components', required: true },
      {
        name: 'multiplier',
        label: 'Multiplier',
        type: 'number',
        step: '0.0001',
        required: true,
        defaultValue: '1',
      },
      ...dateFields,
    ],
    columns: [
      { header: 'Day type', render: (r, o) => labelOf(o.day_types, r.day_type) },
      { header: 'Applies to', render: (r, o) => labelOf(o.components, r.component) },
      { header: 'Multiplier', render: (r) => Number(r.multiplier).toFixed(4) },
      { header: 'Valid', render: validity },
    ],
  },
  {
    key: 'deductions',
    label: 'Deduction types',
    table: 'deduction-types',
    blurb:
      'Kinds of deduction. A lower priority number is taken first when net pay is not enough. A loan with a balance runs down until it is paid.',
    fields: [
      { name: 'name', label: 'Name', type: 'text', required: true },
      { name: 'priority', label: 'Priority (1 = first)', type: 'number', step: '1', required: true, defaultValue: '100' },
      { name: 'is_loan', label: 'It is a loan', type: 'checkbox', defaultValue: false },
      { name: 'has_balance', label: 'It has a balance that runs down', type: 'checkbox', defaultValue: false },
      ...dateFields,
    ],
    columns: [
      { header: 'Name', render: (r) => <span className="font-medium text-gray-900">{plain(r.name)}</span> },
      { header: 'Priority', render: (r) => plain(r.priority) },
      { header: 'Loan', render: (r) => yesNo(r.is_loan) },
      { header: 'Has balance', render: (r) => yesNo(r.has_balance) },
      { header: 'Valid', render: validity },
    ],
  },
  {
    key: 'earnings',
    label: 'Earning types',
    table: 'earning-types',
    blurb: 'Kinds of earning. Taxable earnings count toward taxable income. Recurring earnings are paid every period.',
    fields: [
      { name: 'name', label: 'Name', type: 'text', required: true },
      { name: 'taxable', label: 'It is taxable', type: 'checkbox', defaultValue: true },
      { name: 'recurring', label: 'It is paid every period', type: 'checkbox', defaultValue: false },
      ...dateFields,
    ],
    columns: [
      { header: 'Name', render: (r) => <span className="font-medium text-gray-900">{plain(r.name)}</span> },
      { header: 'Taxable', render: (r) => yesNo(r.taxable) },
      { header: 'Recurring', render: (r) => yesNo(r.recurring) },
      { header: 'Valid', render: validity },
    ],
  },
];