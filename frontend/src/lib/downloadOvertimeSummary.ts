import type { OvertimeSummary } from '../types/attendance';
import { downloadBlob } from './downloadFile';
import { ORG_NAME } from './printDtr';

const csvCell = (value: string | number) => `"${String(value).replace(/"/g, '""')}"`;

// "DELA CRUZ, Juan Santos Jr."
function formalName(user: OvertimeSummary['rows'][number]['user']) {
  if (!user) return 'Unknown employee';
  const rest = [user.first_name, user.middle_name, user.suffix].filter(Boolean).join(' ');
  return `${user.last_name.toUpperCase()}, ${rest}`;
}

/** Downloads the approved overtime of a period as a CSV file (for payroll). Hours are decimal, e.g. 3.50. */
export function downloadOvertimeSummaryCsv(summary: OvertimeSummary) {
  const from = summary.date_from.slice(0, 10);
  const to = summary.date_to.slice(0, 10);

  const lines: (string | number)[][] = [
    [ORG_NAME],
    ['APPROVED OVERTIME SUMMARY'],
    [`${from} to ${to}`],
    [],
    ['Employee ID', 'Name', 'Department', 'Unit / Section', 'Approved requests', 'Approved overtime (hours)'],
    ...summary.rows.map((row) => [
      row.employment_id ?? '',
      formalName(row.user),
      row.department_name ?? '',
      row.unit_section_name ?? '',
      row.requests_count,
      row.approved_hours.toFixed(2),
    ]),
    [
      'TOTAL',
      `${summary.totals.employees} employee(s)`,
      '',
      '',
      summary.totals.requests,
      summary.totals.approved_hours.toFixed(2),
    ],
  ];

  // BOM so Excel reads special characters correctly
  const csv = '\uFEFF' + lines.map((line) => line.map(csvCell).join(',')).join('\r\n');
  downloadBlob(new Blob([csv], { type: 'text/csv;charset=utf-8' }), `Overtime_Summary_${from}_to_${to}.csv`);
}