import { AlertTriangle, Check } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import Button from '../../components/Button/Button';
import PayrollBreakdownModal from '../../components/payroll/PayrollBreakdownModal';
import RemarkModal from '../../components/payroll/RemarkModal';
import { RunResultsTable, RunTotalsCards } from '../../components/payroll/RunResults';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatDate, formatRange, statusTones } from '../../lib/payrollPeriod';
import { payrollDashboardService } from '../../services/payrollDashboardService';
import { payrollRunService } from '../../services/payrollRunService';
import type { Readiness } from '../../types/attendanceSummary';
import type { DashboardPeriodOption } from '../../types/payrollDashboard';
import type { RunOverview, RunRow } from '../../types/payrollRun';

const STEPS = ['Readiness check', 'Compute', 'Review', 'Submit', 'Admin approves'];

// Which of the five steps the run is at
function currentStep(status: string, computed: number): number {
  if (status === 'Draft' || status === 'Open') return computed > 0 ? 2 : 0;
  if (status === 'Computed') return 2;
  return 4;
}

const isActive = (status?: string) => status === 'queued' || status === 'running';

// Payroll Run workspace (payroll step P6): readiness check, compute, review, hold, and submit for approval.
// Admin approves and releases on the Payroll Approvals screen.
export default function PayrollRun() {
  const { periodId } = useParams();
  const navigate = useNavigate();
  const toast = useToast();

  const [options, setOptions] = useState<DashboardPeriodOption[]>([]);
  const [defaultId, setDefaultId] = useState<number | null>(null);
  const [optionsLoaded, setOptionsLoaded] = useState(false);

  const id = periodId ? Number(periodId) : defaultId;

  const [data, setData] = useState<RunOverview | null>(null);
  const [loading, setLoading] = useState(false);
  const [readiness, setReadiness] = useState<Readiness | null>(null);
  const [checking, setChecking] = useState(false);
  const [computing, setComputing] = useState(false);

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [status, setStatus] = useState<'' | 'held' | 'active'>('');
  const [flaggedOnly, setFlaggedOnly] = useState(false);
  const [page, setPage] = useState(1);

  const [viewId, setViewId] = useState<number | null>(null);
  const [holding, setHolding] = useState<RunRow | null>(null);
  const [submitting, setSubmitting] = useState(false);

  // The periods to pick from, and the one payroll is working on now
  useEffect(() => {
    payrollDashboardService
      .show()
      .then((res) => {
        setOptions(res.data.periods);
        setDefaultId(res.data.period?.id ?? null);
      })
      .catch((err) => toast.error(getErrorMessage(err)))
      .finally(() => setOptionsLoaded(true));
  }, [toast]);

  const load = useCallback(
    async (quiet = false) => {
      if (!id) return;
      if (!quiet) setLoading(true);

      try {
        const res = await payrollRunService.overview(id, {
          employee: debouncedSearch || undefined,
          status: status || undefined,
          flagged: flaggedOnly ? 1 : undefined,
          page,
        });
        setData(res.data);
      } catch (err) {
        toast.error(getErrorMessage(err));
      } finally {
        setLoading(false);
      }
    },
    [id, debouncedSearch, status, flaggedOnly, page, toast],
  );

  useEffect(() => {
    load();
  }, [load]);

  // A new period starts with a clean screen
  useEffect(() => {
    setReadiness(null);
    setPage(1);
  }, [id]);

  const active = isActive(data?.progress?.status);

  // While the computation runs in the background, ask for its progress every two seconds
  useEffect(() => {
    if (!active || !id) return;

    const timer = window.setInterval(async () => {
      try {
        const res = await payrollRunService.progress(id);
        const progress = res.data;

        setData((current) => (current ? { ...current, progress } : current));

        if (progress && !isActive(progress.status)) {
          window.clearInterval(timer);

          if (progress.status === 'done') toast.success('The computation is finished.');
          else toast.error(progress.message || 'The computation failed.');

          load(true);
        }
      } catch {
        // a missed poll is fine, the next one will catch up
      }
    }, 2000);

    return () => window.clearInterval(timer);
  }, [active, id, load, toast]);

  async function checkReadiness() {
    if (!id) return;
    setChecking(true);

    try {
      setReadiness((await payrollRunService.readiness(id)).data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setChecking(false);
    }
  }

  async function compute() {
    if (!id) return;
    setComputing(true);

    try {
      const res = await payrollRunService.compute(id);
      toast.success(res.message);
      setData((current) => (current ? { ...current, progress: res.data } : current));
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setComputing(false);
    }
  }

  async function release(row: RunRow) {
    try {
      const res = await payrollRunService.hold(row.id, false);
      toast.success(`${row.full_name} is back in the run.${res.data.held ? '' : ''}`);
      await load(true);
    } catch (err) {
      toast.error(getErrorMessage(err));
    }
  }

  function onHold(row: RunRow) {
    if (row.held) release(row);
    else setHolding(row);
  }

  const period = data?.period;
  const step = period && data ? currentStep(period.status, data.summary.computed) : 0;
  const progress = data?.progress ?? null;
  const editable = period?.can_compute === true;

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">Payroll Run</h2>
          <p className="text-sm text-gray-500">Check, compute, review and send the payroll to Admin for approval.</p>
        </div>

        <label className="text-xs text-gray-500">
          Period
          <select
            className="input mt-1 w-auto min-w-64"
            value={id ?? ''}
            onChange={(e) => navigate(`/payroll/run/${e.target.value}`)}
            disabled={options.length === 0}
          >
            {options.length === 0 && <option value="">No payroll period yet</option>}
            {options.map((p) => (
              <option key={p.id} value={p.id}>
                {formatRange(p.period_start, p.period_end)} ({p.status})
              </option>
            ))}
          </select>
        </label>
      </div>

      {!id ? (
        <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
          {optionsLoaded ? (
            <>
              There is no payroll period yet.{' '}
              <Link to="/payroll/periods" className="font-medium text-red-700 hover:underline">
                Create the periods
              </Link>{' '}
              to start.
            </>
          ) : (
            'Loading...'
          )}
        </div>
      ) : !data || !period ? (
        <p className="rounded-2xl border border-gray-200 bg-white p-10 text-center text-sm text-gray-400">Loading...</p>
      ) : (
        <div className="space-y-4">
          {/* Status and the five steps */}
          <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <div className="flex flex-wrap items-center gap-3">
              <h3 className="text-lg font-semibold text-gray-900">{formatRange(period.period_start, period.period_end)}</h3>
              <span
                className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${
                  statusTones[period.status] ?? ''
                }`}
              >
                {period.status}
              </span>
              {period.pay_date && <span className="text-sm text-gray-500">Pay date {formatDate(period.pay_date)}</span>}
            </div>

            <ol className="mt-4 grid gap-2 sm:grid-cols-5">
              {STEPS.map((label, index) => (
                <li
                  key={label}
                  className={`flex items-center gap-2 rounded-lg px-3 py-2 text-sm ${
                    index < step
                      ? 'bg-emerald-50 text-emerald-700'
                      : index === step
                        ? 'bg-red-50 font-medium text-red-700'
                        : 'bg-gray-50 text-gray-400'
                  }`}
                >
                  <span className="flex h-5 w-5 items-center justify-center rounded-full bg-white text-xs ring-1 ring-inset ring-current">
                    {index < step ? <Check className="h-3 w-3" /> : index + 1}
                  </span>
                  {label}
                </li>
              ))}
            </ol>

            {period.rejection_remark && period.status === 'Computed' && (
              <p className="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <span className="font-medium">Admin sent this run back:</span> {period.rejection_remark}
              </p>
            )}
            {period.status === 'Draft' && (
              <p className="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-600">
                This period is still a draft.{' '}
                <Link to={`/payroll/periods/${period.id}`} className="font-medium text-red-700 hover:underline">
                  Open it
                </Link>{' '}
                to start the run.
              </p>
            )}
            {period.status === 'Under Review' && (
              <p className="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Submitted for approval. Waiting for Admin to approve and release.
              </p>
            )}
            {['Approved', 'Released', 'Closed'].includes(period.status) && (
              <p className="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {period.status === 'Approved'
                  ? 'Approved. Waiting for Admin to release the payroll.'
                  : 'This payroll is released. The results below are locked.'}
              </p>
            )}
          </div>

          {/* Steps 1 and 2: readiness and compute */}
          {editable && (
            <div className="grid gap-4 lg:grid-cols-2">
              <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div className="flex items-center justify-between gap-3">
                  <div>
                    <h3 className="font-semibold text-gray-900">1. Readiness check</h3>
                    <p className="text-sm text-gray-500">Missing schedules, salaries, ID numbers and pending requests.</p>
                  </div>
                  <Button variant="secondary" loading={checking} onClick={checkReadiness}>
                    Check
                  </Button>
                </div>

                {readiness && (
                  <div className="mt-4 text-sm">
                    <p className={`flex items-center gap-2 font-medium ${readiness.ready ? 'text-emerald-700' : 'text-amber-700'}`}>
                      {readiness.ready ? <Check className="h-4 w-4" /> : <AlertTriangle className="h-4 w-4" />}
                      {readiness.ready ? 'Ready to compute.' : `${readiness.blocking} blocking, ${readiness.warnings} warning(s).`}
                      <span className="font-normal text-gray-400">{readiness.employees_checked} employees checked</span>
                    </p>
                    {readiness.employees.length > 0 && (
                      <ul className="mt-2 max-h-48 space-y-1 overflow-y-auto text-xs text-gray-600">
                        {readiness.employees.slice(0, 30).map((e) => (
                          <li key={e.employee_id}>
                            <span className="font-medium text-gray-800">{e.full_name}</span>:{' '}
                            {e.issues.map((i) => i.message).join(' ')}
                          </li>
                        ))}
                      </ul>
                    )}
                    {readiness.blocking > 0 && (
                      <Link to="/payroll/attendance-summaries" className="mt-2 inline-block text-xs font-medium text-red-700 hover:underline">
                        Go to Attendance summaries
                      </Link>
                    )}
                  </div>
                )}
              </div>

              <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div className="flex items-center justify-between gap-3">
                  <div>
                    <h3 className="font-semibold text-gray-900">2. Compute</h3>
                    <p className="text-sm text-gray-500">
                      Attendance, overtime, contributions, tax, deductions and net pay for every employee.
                    </p>
                  </div>
                  <Button loading={computing} disabled={active} onClick={compute}>
                    {data.summary.computed > 0 ? 'Recompute' : 'Compute'}
                  </Button>
                </div>

                {progress && (active || progress.status === 'failed') && (
                  <div className="mt-4">
                    <div className="mb-1 flex justify-between text-xs text-gray-500">
                      <span className={progress.status === 'failed' ? 'text-red-600' : ''}>{progress.message}</span>
                      <span>
                        {progress.done} of {progress.total}
                      </span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-gray-100">
                      <div
                        className={`h-full rounded-full transition-all ${progress.status === 'failed' ? 'bg-red-400' : 'bg-red-600'}`}
                        style={{ width: `${progress.percent}%` }}
                      />
                    </div>
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Step 3: review */}
          {data.summary.computed > 0 && (
            <>
              <RunTotalsCards totals={data.totals} comparison={data.comparison} />

              <div className="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-gray-600">
                <span>{data.summary.computed} computed</span>
                {data.summary.held > 0 && <span>{data.summary.held} on hold (not in the totals)</span>}
                {data.summary.with_flags > 0 && <span className="text-amber-700">{data.summary.with_flags} with flags</span>}
                {data.summary.with_errors > 0 && <span className="text-red-700">{data.summary.with_errors} with errors</span>}
                {data.comparison && (
                  <span className="text-gray-400">
                    Compared with {formatRange(data.comparison.previous_period.period_start, data.comparison.previous_period.period_end)}
                  </span>
                )}
              </div>

              <div className="flex flex-wrap items-end gap-3">
                <input
                  className="input w-full max-w-xs"
                  placeholder="Search name or employee ID"
                  value={search}
                  onChange={(e) => {
                    setSearch(e.target.value);
                    setPage(1);
                  }}
                />
                <select
                  aria-label="Status"
                  className="input w-auto"
                  value={status}
                  onChange={(e) => {
                    setStatus(e.target.value as '' | 'held' | 'active');
                    setPage(1);
                  }}
                >
                  <option value="">All employees</option>
                  <option value="active">In the run</option>
                  <option value="held">On hold</option>
                </select>
                <label className="flex items-center gap-2 pb-2 text-sm text-gray-600">
                  <input
                    type="checkbox"
                    checked={flaggedOnly}
                    onChange={(e) => {
                      setFlaggedOnly(e.target.checked);
                      setPage(1);
                    }}
                    className="h-4 w-4 rounded border-gray-300 text-red-600"
                  />
                  Flagged only
                </label>
              </div>

              <RunResultsTable
                rows={data.rows.data}
                loading={loading}
                page={data.rows.page}
                perPage={data.rows.per_page}
                total={data.rows.total}
                onPage={setPage}
                onView={(row) => setViewId(row.id)}
                onHold={editable ? onHold : undefined}
              />
            </>
          )}

          {/* Employees that are in the period but have no result yet */}
          {data.not_computed.length > 0 && (
            <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm">
              <h3 className="mb-2 flex items-center gap-2 font-semibold text-amber-900">
                <AlertTriangle className="h-4 w-4" />
                {data.not_computed.length} employee{data.not_computed.length === 1 ? '' : 's'} not computed
              </h3>
              <ul className="max-h-48 space-y-1 overflow-y-auto text-amber-900">
                {data.not_computed.map((e) => (
                  <li key={e.employee_id}>
                    <span className="font-medium">{e.full_name}</span>
                    <span className="text-amber-700"> ({e.employment_id ?? 'no ID'})</span>: {e.reason}
                  </li>
                ))}
              </ul>
            </div>
          )}

          {/* Step 4: submit */}
          {period.can_submit && (
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
              <div>
                <h3 className="font-semibold text-gray-900">4. Submit for approval</h3>
                <p className="text-sm text-gray-500">
                  {data.summary.with_errors > 0
                    ? `${data.summary.with_errors} employee(s) still have errors. Check them before you submit.`
                    : 'Admin reviews the totals and the results, then approves and releases.'}
                </p>
              </div>
              <Button disabled={active} onClick={() => setSubmitting(true)}>
                Submit for approval
              </Button>
            </div>
          )}
        </div>
      )}

      {viewId !== null && (
        <PayrollBreakdownModal detailId={viewId} load={payrollRunService.breakdown} onClose={() => setViewId(null)} />
      )}

      {holding && (
        <RemarkModal
          title={`Hold ${holding.full_name}`}
          confirmLabel="Hold"
          label="Reason"
          intro="A held employee is left out of the totals and gets no payslip in this run."
          required
          maxLength={255}
          onConfirm={async (reason) => {
            const res = await payrollRunService.hold(holding.id, true, reason);
            toast.success(res.data.held ? `${holding.full_name} is on hold.` : 'Done.');
            setHolding(null);
            await load(true);
          }}
          onClose={() => setHolding(null)}
        />
      )}

      {submitting && id && (
        <RemarkModal
          title="Submit for approval"
          confirmLabel="Submit"
          label="Note to Admin"
          intro="The run will be locked for editing while Admin reviews it."
          maxLength={500}
          onConfirm={async (note) => {
            const res = await payrollRunService.submit(id, note);
            toast.success(res.message);
            setSubmitting(false);
            await load(true);
          }}
          onClose={() => setSubmitting(false)}
        />
      )}
    </div>
  );
}