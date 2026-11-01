import { AlertTriangle, CheckCircle2, ClipboardCheck, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Button from '../../components/Button/Button';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatDate } from '../../lib/payrollPeriod';
import { attendanceSummaryService } from '../../services/attendanceSummaryService';
import { payrollPeriodService } from '../../services/payrollPeriodService';
import type { AttendanceSummaryData, Readiness } from '../../types/attendanceSummary';
import type { PayrollPeriod } from '../../types/payrollPeriod';
import { StatusBadge } from './PayrollPeriods';

/** 90 minutes -> "1h 30m" */
function hm(minutes: number): string {
  if (!minutes) return '0';
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return `${h ? `${h}h ` : ''}${m ? `${m}m` : ''}`.trim();
}

export default function AttendanceSummaries() {
  const toast = useToast();

  const [periods, setPeriods] = useState<PayrollPeriod[]>([]);
  const [chosen, setChosen] = useState<number | null>(null);
  const [data, setData] = useState<AttendanceSummaryData | null>(null);
  const [readiness, setReadiness] = useState<Readiness | null>(null);
  const [loading, setLoading] = useState(true);
  const [checking, setChecking] = useState(false);
  const [processing, setProcessing] = useState(false);

  // The period shown: the one picked, else the newest period that is open for work, else the newest one
  const periodId =
    chosen ?? (periods.find((p) => p.status === 'Open' || p.status === 'Computed') ?? periods[0])?.id ?? null;

  useEffect(() => {
    payrollPeriodService
      .list({ per_page: 100 })
      .then((res) => setPeriods(res.data.periods.data))
      .catch((err) => toast.error(getErrorMessage(err)))
      .finally(() => setLoading(false));
  }, [toast]);

  const load = useCallback(async () => {
    if (periodId === null) return;
    try {
      setData((await attendanceSummaryService.list(periodId)).data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    }
  }, [periodId, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function check() {
    if (periodId === null) return;
    setChecking(true);
    try {
      setReadiness((await attendanceSummaryService.readiness(periodId)).data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setChecking(false);
    }
  }

  async function process() {
    if (periodId === null) return;
    setProcessing(true);
    try {
      const res = await attendanceSummaryService.process(periodId);
      toast.success(res.message);
      await load();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setProcessing(false);
    }
  }

  const period = data?.period;
  const rows = data?.summaries ?? [];

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Attendance Summaries</h2>
        <p className="text-sm text-gray-500">
          Turns the time logs, approved leave and approved overtime of a period into what the payroll computation
          needs: days present and absent, late and undertime, holiday, rest-day and night hours.
        </p>
      </div>

      <div className="mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
        <label className="text-xs text-gray-500">
          Payroll period
          <select
            className="input mt-1 w-auto min-w-72"
            value={periodId ?? ''}
            onChange={(e) => {
              setChosen(Number(e.target.value));
              setReadiness(null);
              setData(null);
            }}
          >
            {periods.map((p) => (
              <option key={p.id} value={p.id}>
                {formatDate(p.period_start)} to {formatDate(p.period_end)} ({p.status})
              </option>
            ))}
          </select>
        </label>
        {period && <StatusBadge status={period.status} />}
        <div className="ml-auto flex gap-2">
          <Button variant="secondary" loading={checking} onClick={check} disabled={periodId === null}>
            <ClipboardCheck className="mr-1.5 h-4 w-4" />
            Check readiness
          </Button>
          {period?.can_process && (
            <Button loading={processing} onClick={process}>
              <RefreshCw className="mr-1.5 h-4 w-4" />
              {rows.length ? 'Process again' : 'Process attendance'}
            </Button>
          )}
        </div>
      </div>

      {readiness && (
        <div
          className={`mb-4 rounded-2xl border p-4 shadow-sm ${
            readiness.ready ? 'border-green-200 bg-green-50' : 'border-amber-200 bg-amber-50'
          }`}
        >
          <div className="flex items-center gap-2 text-sm font-semibold">
            {readiness.ready ? (
              <CheckCircle2 className="h-5 w-5 text-green-600" />
            ) : (
              <AlertTriangle className="h-5 w-5 text-amber-600" />
            )}
            {readiness.ready ? 'Ready for payroll.' : `${readiness.blocking} problem(s) to fix before payroll.`}
            <span className="font-normal text-gray-600">
              {readiness.employees_checked} employees checked
              {readiness.warnings ? `, ${readiness.warnings} warning(s)` : ''}.
            </span>
          </div>
          {readiness.employees.length > 0 && (
            <ul className="mt-3 space-y-2 text-sm">
              {readiness.employees.map((e) => (
                <li key={e.employee_id}>
                  <span className="font-medium text-gray-900">{e.full_name}</span>
                  <span className="text-gray-500"> {e.employment_id}</span>
                  <ul className="ml-4 list-disc text-gray-700">
                    {e.issues.map((i) => (
                      <li key={i.code} className={i.severity === 'warning' ? 'text-gray-500' : ''}>
                        {i.message}
                      </li>
                    ))}
                  </ul>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Employee</th>
                <th className="px-4 py-3 text-right">Scheduled</th>
                <th className="px-4 py-3 text-right">Present</th>
                <th className="px-4 py-3 text-right">Absent</th>
                <th className="px-4 py-3 text-right">Paid leave</th>
                <th className="px-4 py-3 text-right">Regular</th>
                <th className="px-4 py-3 text-right">Late</th>
                <th className="px-4 py-3 text-right">Undertime</th>
                <th className="px-4 py-3 text-right">Holiday</th>
                <th className="px-4 py-3 text-right">Rest day</th>
                <th className="px-4 py-3 text-right">Night</th>
                <th className="px-4 py-3 text-right">Overtime</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={12} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : rows.length ? (
                rows.map((r) => (
                  <tr key={r.employee_id} className="border-t border-gray-100 hover:bg-gray-50">
                    <td className="whitespace-nowrap px-4 py-3">
                      <div className="font-medium text-gray-900">{r.full_name}</div>
                      <div className="text-xs text-gray-500">{r.employment_id}</div>
                    </td>
                    <td className="px-4 py-3 text-right">{r.scheduled_days}</td>
                    <td className="px-4 py-3 text-right">{r.present_days}</td>
                    <td className={`px-4 py-3 text-right ${r.absent_days ? 'font-medium text-red-700' : ''}`}>
                      {r.absent_days}
                    </td>
                    <td className="px-4 py-3 text-right">{r.paid_leave_days}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{hm(r.regular_minutes)}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{hm(r.late_minutes)}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{hm(r.undertime_minutes)}</td>
                    <td
                      className="whitespace-nowrap px-4 py-3 text-right"
                      title={`Regular holiday ${hm(r.regular_holiday_minutes)}, special ${hm(r.special_holiday_minutes)}`}
                    >
                      {hm(r.regular_holiday_minutes + r.special_holiday_minutes)}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{hm(r.rest_day_minutes)}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{hm(r.night_minutes)}</td>
                    <td className="whitespace-nowrap px-4 py-3 text-right">{hm(r.overtime_minutes)}</td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={12} className="px-4 py-12 text-center text-gray-400">
                    Nothing processed for this period yet.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
        {data?.computed_at && (
          <div className="border-t border-gray-100 px-4 py-3 text-xs text-gray-500">
            Last processed {new Date(data.computed_at).toLocaleString('en-PH')}
          </div>
        )}
      </div>
    </div>
  );
}