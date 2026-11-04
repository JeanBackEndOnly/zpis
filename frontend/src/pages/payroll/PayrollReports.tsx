import { AlertTriangle, Check, FileSpreadsheet, FileText, Sheet } from 'lucide-react';
import { isAxiosError } from 'axios';
import { useEffect, useMemo, useState } from 'react';
import Button from '../../components/Button/Button';
import EmployeePicker from '../../components/payroll/EmployeePicker';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatDate, formatRange } from '../../lib/payrollPeriod';
import {
  agencyLabels,
  blobErrorMessage,
  formatCell,
  formatMoney,
  groupByLabels,
  isNumeric,
  methodLabels,
  reconciliationFields,
  reportUses,
} from '../../lib/payrollReport';
import { saveBlob } from '../../lib/pdfFile';
import { payrollReportService } from '../../services/payrollReportService';
import type {
  Agency,
  PaymentMethod,
  RegisterGroupBy,
  ReportData,
  ReportFormat,
  ReportKey,
  ReportOptions,
  ReportParams,
} from '../../types/payrollReport';

interface PickedEmployee {
  id: number;
  label: string;
}

// Payroll Reports (payroll step P10). Reads the saved results of approved and released periods only.
// Register, contributions, deductions, overtime, attendance deductions, release list and payroll history.
// Every report can be exported to PDF, Excel or CSV, and every export is recorded in the activity log.
export default function PayrollReports() {
  const toast = useToast();

  const [options, setOptions] = useState<ReportOptions | null>(null);
  const [report, setReport] = useState<ReportKey>('register');

  const [periodId, setPeriodId] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [unitId, setUnitId] = useState('');
  const [groupBy, setGroupBy] = useState<RegisterGroupBy>('employee');
  const [agency, setAgency] = useState<Agency>('sss');
  const [method, setMethod] = useState<'' | PaymentMethod>('');
  const [employee, setEmployee] = useState<PickedEmployee | null>(null);
  const [year, setYear] = useState('');

  const [data, setData] = useState<ReportData | null>(null);
  const [loading, setLoading] = useState(false);
  const [exporting, setExporting] = useState<ReportFormat | null>(null);

  // The reports, the periods that can be reported on, the departments and the units
  useEffect(() => {
    let cancelled = false;

    payrollReportService
      .options()
      .then((res) => {
        if (cancelled) return;
        setOptions(res.data);
        setPeriodId((current) => current || String(res.data.periods[0]?.id ?? ''));
      })
      .catch((err) => {
        if (!cancelled) toast.error(getErrorMessage(err));
      });

    return () => {
      cancelled = true;
    };
  }, [toast]);

  const uses = reportUses[report];

  // null while a required filter is still missing (nothing is loaded then)
  const params = useMemo<ReportParams | null>(() => {
    if (uses.employee ? !employee : !periodId) return null;

    const p: ReportParams = {};
    if (uses.period && periodId) p.period_id = Number(periodId);
    if (uses.employee && employee) p.employee_id = employee.id;
    if (uses.scope && departmentId) p.department_id = Number(departmentId);
    if (uses.scope && unitId) p.unit_section_id = Number(unitId);
    if (uses.groupBy) p.group_by = groupBy;
    if (uses.agency) p.agency = agency;
    if (uses.method && method) p.payment_method = method;
    if (uses.employee && year) p.year = Number(year);

    return p;
  }, [uses, periodId, employee, departmentId, unitId, groupBy, agency, method, year]);

  useEffect(() => {
    if (!params) return;

    let cancelled = false;
    setLoading(true);

    payrollReportService
      .show(report, params)
      .then((res) => {
        if (!cancelled) setData(res.data);
      })
      .catch((err) => {
        if (!cancelled) {
          setData(null);
          toast.error(getErrorMessage(err));
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [report, params, toast]);

  // Never show the rows of the previous report under the headings of the new one
  const current = params && data && data.report === report ? data : null;

  const periods = options?.periods ?? [];
  const units = (options?.unit_sections ?? []).filter(
    (u) => !departmentId || String(u.department_id) === departmentId,
  );
  const years = useMemo(
    () =>
      [...new Set(periods.map((p) => Number(p.period_end.slice(0, 4))))].sort((a, b) => b - a),
    [periods],
  );
  const info = options?.reports.find((r) => r.key === report);

  async function exportFile(format: ReportFormat) {
    if (!params) return;

    setExporting(format);
    try {
      const blob = await payrollReportService.export(report, format, params);
      saveBlob(blob, `${report}${periodId && uses.period ? `-period-${periodId}` : ''}.${format}`);
    } catch (err) {
      const fallback = getErrorMessage(err);
      toast.error(isAxiosError(err) ? await blobErrorMessage(err.response?.data, fallback) : fallback);
    } finally {
      setExporting(null);
    }
  }

  const hasRows = (current?.rows.length ?? 0) > 0;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Payroll Reports</h2>
        <p className="text-sm text-gray-500">
          Reports are made from the saved results of periods that are approved or released, so they never change
          when a rate or attendance changes later. Every export is recorded in the activity log.
        </p>
      </div>

      {/* Which report */}
      <div className="mb-4 flex flex-wrap gap-2">
        {(options?.reports ?? []).map((r) => (
          <button
            key={r.key}
            type="button"
            onClick={() => setReport(r.key)}
            className={`rounded-lg border px-3 py-2 text-sm font-medium transition ${
              report === r.key
                ? 'border-red-600 bg-red-50 text-red-700'
                : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50'
            }`}
          >
            {r.title}
          </button>
        ))}
      </div>
      {info && <p className="mb-4 text-sm text-gray-500">{info.description}</p>}

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        {/* Filters */}
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          {uses.period && (
            <label className="text-xs text-gray-500">
              Period
              <select
                className="input mt-1 w-auto min-w-64"
                value={periodId}
                onChange={(e) => setPeriodId(e.target.value)}
              >
                {periods.length === 0 && <option value="">No approved or released period yet</option>}
                {periods.map((p) => (
                  <option key={p.id} value={p.id}>
                    {formatRange(p.period_start, p.period_end)} ({p.status})
                  </option>
                ))}
              </select>
            </label>
          )}

          {uses.employee && (
            <>
              <div className="w-72 text-xs text-gray-500">
                <span className="mb-1 block">Employee</span>
                <EmployeePicker value={employee} onChange={setEmployee} />
              </div>
              <label className="text-xs text-gray-500">
                Year
                <select className="input mt-1 w-auto min-w-32" value={year} onChange={(e) => setYear(e.target.value)}>
                  <option value="">All years</option>
                  {years.map((y) => (
                    <option key={y} value={y}>
                      {y}
                    </option>
                  ))}
                </select>
              </label>
            </>
          )}

          {uses.scope && (
            <>
              <label className="text-xs text-gray-500">
                Department
                <select
                  className="input mt-1 w-auto min-w-44"
                  value={departmentId}
                  onChange={(e) => {
                    setDepartmentId(e.target.value);
                    setUnitId('');
                  }}
                >
                  <option value="">All departments</option>
                  {(options?.departments ?? []).map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.department_name}
                    </option>
                  ))}
                </select>
              </label>
              <label className="text-xs text-gray-500">
                Unit / section
                <select
                  className="input mt-1 w-auto min-w-44"
                  value={unitId}
                  onChange={(e) => setUnitId(e.target.value)}
                >
                  <option value="">All units / sections</option>
                  {units.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.unit_section_name}
                    </option>
                  ))}
                </select>
              </label>
            </>
          )}

          {uses.groupBy && (
            <label className="text-xs text-gray-500">
              Show by
              <select
                className="input mt-1 w-auto min-w-36"
                value={groupBy}
                onChange={(e) => setGroupBy(e.target.value as RegisterGroupBy)}
              >
                {(Object.keys(groupByLabels) as RegisterGroupBy[]).map((k) => (
                  <option key={k} value={k}>
                    {groupByLabels[k]}
                  </option>
                ))}
              </select>
            </label>
          )}

          {uses.agency && (
            <label className="text-xs text-gray-500">
              Contribution
              <select
                className="input mt-1 w-auto min-w-40"
                value={agency}
                onChange={(e) => setAgency(e.target.value as Agency)}
              >
                {(Object.keys(agencyLabels) as Agency[]).map((k) => (
                  <option key={k} value={k}>
                    {agencyLabels[k]}
                  </option>
                ))}
              </select>
            </label>
          )}

          {uses.method && (
            <label className="text-xs text-gray-500">
              Paid by
              <select
                className="input mt-1 w-auto min-w-36"
                value={method}
                onChange={(e) => setMethod(e.target.value as '' | PaymentMethod)}
              >
                <option value="">Cash and bank</option>
                {(Object.keys(methodLabels) as PaymentMethod[]).map((k) => (
                  <option key={k} value={k}>
                    {methodLabels[k]}
                  </option>
                ))}
              </select>
            </label>
          )}

          <div className="ml-auto flex flex-wrap gap-2">
            <Button
              variant="secondary"
              disabled={!hasRows}
              loading={exporting === 'pdf'}
              onClick={() => exportFile('pdf')}
            >
              <FileText className="mr-1.5 h-4 w-4" />
              PDF
            </Button>
            <Button
              variant="secondary"
              disabled={!hasRows}
              loading={exporting === 'xlsx'}
              onClick={() => exportFile('xlsx')}
            >
              <FileSpreadsheet className="mr-1.5 h-4 w-4" />
              Excel
            </Button>
            <Button
              variant="secondary"
              disabled={!hasRows}
              loading={exporting === 'csv'}
              onClick={() => exportFile('csv')}
            >
              <Sheet className="mr-1.5 h-4 w-4" />
              CSV
            </Button>
          </div>
        </div>

        {/* Result */}
        {current && (
          <div className="border-b border-gray-100 px-4 py-3 text-sm text-gray-600">
            <span className="font-medium text-gray-900">{current.title}</span>
            {current.subtitle && <span> · {current.subtitle}</span>}
            <span className="text-gray-400"> · {current.rows.length} row{current.rows.length === 1 ? '' : 's'}</span>
          </div>
        )}

        <div className="max-h-[70vh] overflow-auto">
          <table className="w-full text-left text-sm">
            <thead className="sticky top-0 bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                {(current?.columns ?? []).map((c) => (
                  <th key={c.key} className={`whitespace-nowrap px-4 py-3 ${isNumeric(c.type) ? 'text-right' : ''}`}>
                    {c.label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {!params ? (
                <tr>
                  <td className="px-4 py-12 text-center text-gray-400">
                    {uses.employee
                      ? 'Pick an employee to see the payroll history.'
                      : 'There is no approved or released period yet. Reports appear after Admin approves a run.'}
                  </td>
                </tr>
              ) : loading && !current ? (
                <tr>
                  <td className="px-4 py-12 text-center text-gray-400">Loading...</td>
                </tr>
              ) : current && current.rows.length === 0 ? (
                <tr>
                  <td colSpan={current.columns.length} className="px-4 py-12 text-center text-gray-400">
                    There is no data for this report with these filters.
                  </td>
                </tr>
              ) : (
                current?.rows.map((row, i) => (
                  <tr key={i} className="border-t border-gray-100 transition hover:bg-gray-50">
                    {current.columns.map((c) => (
                      <td
                        key={c.key}
                        className={`whitespace-nowrap px-4 py-2.5 ${
                          isNumeric(c.type) ? 'text-right tabular-nums text-gray-700' : 'text-gray-700'
                        }`}
                      >
                        {formatCell(c, row)}
                      </td>
                    ))}
                  </tr>
                ))
              )}
            </tbody>
            {current && hasRows && Object.keys(current.totals).length > 0 && (
              <tfoot className="sticky bottom-0 bg-gray-50 text-sm font-semibold text-gray-900">
                <tr className="border-t border-gray-300">
                  {current.columns.map((c, i) => (
                    <td key={c.key} className={`whitespace-nowrap px-4 py-3 ${isNumeric(c.type) ? 'text-right tabular-nums' : ''}`}>
                      {i === 0 ? 'Total' : c.key in current.totals ? formatCell(c, current.totals) : ''}
                    </td>
                  ))}
                </tr>
              </tfoot>
            )}
          </table>
        </div>
      </div>

      {/* Release list: how many are paid in cash and how many by bank */}
      {current?.summary && current.summary.length > 0 && (
        <div className="mt-4 grid gap-3 sm:grid-cols-2">
          {current.summary.map((s) => (
            <div key={s.label} className="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
              <p className="text-xs text-gray-500">{s.label}</p>
              <p className="mt-1 text-lg font-semibold tabular-nums text-gray-900">{formatMoney(s.amount)}</p>
              <p className="text-xs text-gray-500">
                {s.count} employee{s.count === 1 ? '' : 's'}
              </p>
            </div>
          ))}
        </div>
      )}

      {/* Register: the payslip totals must equal the register totals */}
      {current?.reconciliation && (
        <div
          className={`mt-4 rounded-2xl border p-4 text-sm ${
            current.reconciliation.matches
              ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
              : 'border-amber-200 bg-amber-50 text-amber-900'
          }`}
        >
          <div className="flex items-center gap-2 font-medium">
            {current.reconciliation.matches ? (
              <Check className="h-4 w-4" />
            ) : (
              <AlertTriangle className="h-4 w-4" />
            )}
            {current.reconciliation.matches
              ? `Reconciled: payslip totals equal the register totals (${current.reconciliation.compared} employees checked).`
              : 'Payslip totals do not equal the register totals yet.'}
          </div>

          {current.reconciliation.missing_payslips > 0 && (
            <p className="mt-1">
              {current.reconciliation.missing_payslips} employee
              {current.reconciliation.missing_payslips === 1 ? ' has' : 's have'} no payslip yet. Generate the
              payslips in All Payslips, then run this report again.
            </p>
          )}

          {current.reconciliation.compared > 0 && (
            <div className="mt-3 overflow-x-auto">
              <table className="text-left text-xs">
                <thead className="text-gray-600">
                  <tr>
                    <th className="pr-6 pb-1 font-medium">Total</th>
                    <th className="pr-6 pb-1 text-right font-medium">Register</th>
                    <th className="pr-6 pb-1 text-right font-medium">Payslips</th>
                  </tr>
                </thead>
                <tbody>
                  {(Object.keys(reconciliationFields) as (keyof typeof reconciliationFields)[]).map((k) => (
                    <tr key={k}>
                      <td className="pr-6 py-0.5">{reconciliationFields[k]}</td>
                      <td className="pr-6 py-0.5 text-right tabular-nums">
                        {formatMoney(current.reconciliation?.register[k])}
                      </td>
                      <td className="pr-6 py-0.5 text-right tabular-nums">
                        {formatMoney(current.reconciliation?.payslips[k])}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {current.reconciliation.mismatches.length > 0 && (
            <div className="mt-3">
              <p className="font-medium">
                {current.reconciliation.mismatch_count} difference
                {current.reconciliation.mismatch_count === 1 ? '' : 's'}
                {current.reconciliation.mismatch_count > current.reconciliation.mismatches.length
                  ? ` (first ${current.reconciliation.mismatches.length} shown)`
                  : ''}
                :
              </p>
              <ul className="mt-1 list-disc pl-5 text-xs">
                {current.reconciliation.mismatches.map((m, i) => (
                  <li key={i}>
                    {m.name} ({m.employment_id ?? 'no ID'}) · {reconciliationFields[m.field]}: register{' '}
                    {formatMoney(m.register)}, payslip {formatMoney(m.payslip)}
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}

      {current && (
        <p className="mt-3 text-xs text-gray-400">
          Made {new Date(current.generated_at).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' })}
          {periodId && uses.period
            ? ` from the saved results of ${formatPeriodLabel(periods.find((p) => String(p.id) === periodId))}.`
            : '.'}
        </p>
      )}
    </div>
  );
}

function formatPeriodLabel(p: { period_start: string; pay_date: string | null } | undefined): string {
  if (!p) return 'this period';
  return `the period starting ${formatDate(p.period_start)}`;
}