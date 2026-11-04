import { ChevronLeft, ChevronRight, Download, Eye, FilePlus2, Printer, RotateCcw, Search } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import Button from '../Button/Button';
import Modal from '../Modal/Modal';
import PayslipDocument from './PayslipDocument';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import { printBlob, saveBlob } from '../../lib/pdfFile';
import type { PaginatedResponse } from '../../types/api';
import type {
  AllPayslipDetail,
  AllPayslipOptions,
  AllPayslipRow,
  AllPayslipsApi,
  PayslipState,
} from '../../types/payslip';

const PER_PAGE = 15;

interface Props {
  service: AllPayslipsApi;
  description: string;
  // Admin and Payroll see draft payslips too (step A6 and P9). HR sees released payslips only (step H2).
  includeDrafts: boolean;
}

function StateBadge({ state }: { state: PayslipState }) {
  return state === 'released' ? (
    <span className="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
      Released
    </span>
  ) : (
    <span className="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20">
      Draft
    </span>
  );
}

// The All Payslips screen shared by HR (step H2), Admin (step A6) and Payroll (step P9).
// Search by employee name or ID, department and period. Open, download and print.
// Every view is logged with who opened whose payslip.
// Payroll only: the service also has generate (batch draft payslips of a period) and reprint.
export default function AllPayslipsPage({ service, description, includeDrafts }: Props) {
  const toast = useToast();

  const [options, setOptions] = useState<AllPayslipOptions>({ periods: [], departments: [] });

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search.trim());
  const [department, setDepartment] = useState('');
  const [period, setPeriod] = useState('');
  const [state, setState] = useState<'' | PayslipState>('');
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);

  const [data, setData] = useState<PaginatedResponse<AllPayslipRow> | null>(null);
  const [loadedKey, setLoadedKey] = useState('');
  const requestId = useRef(0);

  const [opening, setOpening] = useState<number | null>(null);
  const [detail, setDetail] = useState<AllPayslipDetail | null>(null);
  const [busy, setBusy] = useState<'download' | 'print' | 'reprint' | null>(null);

  const [confirmGenerate, setConfirmGenerate] = useState(false);
  const [generating, setGenerating] = useState(false);

  const loadOptions = useCallback(() => {
    service
      .options()
      .then((res) => setOptions(res.data))
      .catch((err) => toast.error(getErrorMessage(err)));
  }, [service, toast]);

  // Filter choices (periods, departments)
  useEffect(() => {
    loadOptions();
  }, [loadOptions]);

  // The list. A late answer of an older request is ignored. "Loading" is true until the answer of the
  // current filters has arrived.
  const params = {
    search: debouncedSearch || undefined,
    department_id: department ? Number(department) : undefined,
    period_id: period ? Number(period) : undefined,
    state: state || undefined,
    page,
    per_page: PER_PAGE,
  };
  const requestKey = `${reloadKey}|${JSON.stringify(params)}`;
  const loading = loadedKey !== requestKey;

  useEffect(() => {
    const id = ++requestId.current;

    service
      .list(JSON.parse(requestKey.slice(requestKey.indexOf('|') + 1)))
      .then((res) => {
        if (id === requestId.current) setData(res.data);
      })
      .catch((err) => {
        if (id === requestId.current) toast.error(getErrorMessage(err));
      })
      .finally(() => {
        if (id === requestId.current) setLoadedKey(requestKey);
      });
  }, [service, requestKey, toast]);

  async function open(id: number) {
    setOpening(id);
    try {
      const res = await service.show(id);
      setDetail(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setOpening(null);
    }
  }

  function fileName(d: AllPayslipDetail) {
    const id = (d.data.employee.employment_id ?? 'employee').replace(/[^A-Za-z0-9_-]/g, '');
    return `payslip-${id}-${d.data.period.start}-to-${d.data.period.end}.pdf`;
  }

  async function download() {
    if (!detail) return;
    setBusy('download');
    try {
      saveBlob(await service.pdf(detail.id, true), fileName(detail));
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(null);
    }
  }

  async function print() {
    if (!detail) return;
    setBusy('print');
    try {
      printBlob(await service.pdf(detail.id));
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(null);
    }
  }

  // Payroll only: the same file again, recorded as a reprint in the activity log
  async function reprint() {
    if (!detail || !service.reprint) return;
    setBusy('reprint');
    try {
      saveBlob(await service.reprint(detail.id), fileName(detail));
      toast.success('Reprint saved and recorded.');
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(null);
    }
  }

  // Payroll only: draft payslips for everyone in the chosen period (employees on hold are skipped)
  const selectedPeriod = options.periods.find((p) => String(p.id) === period);
  const canGenerate = Boolean(service.generate && selectedPeriod?.can_generate);

  async function generate() {
    if (!service.generate || !selectedPeriod) return;
    setGenerating(true);
    try {
      const res = await service.generate(selectedPeriod.id);
      const skipped = Object.keys(res.data.skipped).length;
      toast.success(skipped > 0 ? `${res.message} ${skipped} skipped.` : res.message);
      setConfirmGenerate(false);
      setPage(1);
      setReloadKey((k) => k + 1);
      loadOptions();
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setGenerating(false);
    }
  }

  const rows = data?.data ?? [];
  const filtered = Boolean(debouncedSearch || department || period || state);
  const lastPage = data?.last_page ?? 1;
  const noun = includeDrafts ? 'payslip' : 'released payslip';

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">All Payslips</h2>
        <p className="text-sm text-gray-500">{description}</p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="min-w-[220px] flex-1 text-xs text-gray-500">
            Employee name or ID
            <div className="relative mt-1">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
              <input
                className="input pl-9"
                placeholder="Search by name or employment ID"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                }}
              />
            </div>
          </label>

          <label className="text-xs text-gray-500">
            Department
            <select
              className="input mt-1"
              value={department}
              onChange={(e) => {
                setDepartment(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All departments</option>
              {options.departments.map((d) => (
                <option key={d.id} value={d.id}>
                  {d.department_name}
                </option>
              ))}
            </select>
          </label>

          <label className="text-xs text-gray-500">
            Period
            <select
              className="input mt-1"
              value={period}
              onChange={(e) => {
                setPeriod(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All periods</option>
              {options.periods.map((p) => (
                <option key={p.id} value={p.id}>
                  {formatDate(p.period_start)} to {formatDate(p.period_end)}
                  {service.generate ? ` (${p.status})` : ''}
                </option>
              ))}
            </select>
          </label>

          {includeDrafts && (
            <label className="text-xs text-gray-500">
              Status
              <select
                className="input mt-1"
                value={state}
                onChange={(e) => {
                  setState(e.target.value as '' | PayslipState);
                  setPage(1);
                }}
              >
                <option value="">Released and draft</option>
                <option value="released">Released only</option>
                <option value="draft">Draft only</option>
              </select>
            </label>
          )}

          {service.generate && (
            <Button disabled={!canGenerate} onClick={() => setConfirmGenerate(true)}>
              <FilePlus2 className="mr-1.5 h-4 w-4" />
              Generate drafts
            </Button>
          )}
        </div>

        {service.generate && !period && (
          <p className="border-b border-gray-100 bg-gray-50 px-4 py-2 text-xs text-gray-500">
            To make draft payslips, choose a period whose run is computed, under review or approved.
          </p>
        )}

        {service.generate && period && !canGenerate && (
          <p className="border-b border-gray-100 bg-gray-50 px-4 py-2 text-xs text-gray-500">
            Draft payslips can only be made for a computed, under review or approved period. This period is{' '}
            {selectedPeriod?.status ?? 'not available'}.
          </p>
        )}

        {loading && !data ? (
          <p className="p-8 text-center text-sm text-gray-500">Loading payslips...</p>
        ) : rows.length === 0 ? (
          <p className="p-8 text-center text-sm text-gray-500">
            {filtered ? `No ${noun} matches your search.` : `There is no ${noun} yet.`}
          </p>
        ) : (
          <div className={`overflow-x-auto transition-opacity ${loading ? 'opacity-60' : ''}`}>
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                <tr>
                  <th className="px-4 py-3 font-medium">Employee</th>
                  <th className="px-4 py-3 font-medium">Department</th>
                  <th className="px-4 py-3 font-medium">Period</th>
                  <th className="px-4 py-3 font-medium">Pay date</th>
                  {includeDrafts && <th className="px-4 py-3 font-medium">Status</th>}
                  <th className="px-4 py-3 text-right font-medium">Net pay</th>
                  <th className="px-4 py-3" />
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <tr key={r.id} className="border-t border-gray-100">
                    <td className="px-4 py-3">
                      <p className="font-medium">{r.full_name}</p>
                      <p className="text-xs text-gray-500">{r.employment_id ?? '—'}</p>
                    </td>
                    <td className="px-4 py-3 text-gray-600">{r.department ?? '—'}</td>
                    <td className="px-4 py-3 text-gray-600">
                      {formatDate(r.period_start)} to {formatDate(r.period_end)}
                    </td>
                    <td className="px-4 py-3 text-gray-600">{r.pay_date ? formatDate(r.pay_date) : '—'}</td>
                    {includeDrafts && (
                      <td className="px-4 py-3">
                        <StateBadge state={r.state} />
                      </td>
                    )}
                    <td className="px-4 py-3 text-right font-semibold">{peso(r.net)}</td>
                    <td className="px-4 py-3 text-right">
                      <Button variant="secondary" loading={opening === r.id} onClick={() => open(r.id)}>
                        <Eye className="mr-1.5 h-4 w-4" />
                        View
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {data && data.total > 0 && (
          <div className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <p>
              Page {data.current_page} of {lastPage} · {data.total} payslip{data.total === 1 ? '' : 's'}
            </p>
            <div className="flex gap-2">
              <Button variant="secondary" disabled={page <= 1 || loading} onClick={() => setPage((p) => p - 1)}>
                <ChevronLeft className="mr-1 h-4 w-4" />
                Previous
              </Button>
              <Button
                variant="secondary"
                disabled={page >= lastPage || loading}
                onClick={() => setPage((p) => p + 1)}
              >
                Next
                <ChevronRight className="ml-1 h-4 w-4" />
              </Button>
            </div>
          </div>
        )}
      </div>

      <Modal open={detail !== null} title="Payslip" size="lg" onClose={() => setDetail(null)}>
        {detail && (
          <>
            <PayslipDocument payslip={detail.data} />

            <div className="mt-6 flex flex-wrap justify-end gap-2 border-t border-gray-100 pt-4">
              {service.reprint && (
                <Button variant="secondary" loading={busy === 'reprint'} onClick={reprint}>
                  <RotateCcw className="mr-1.5 h-4 w-4" />
                  Reprint
                </Button>
              )}
              <Button variant="secondary" loading={busy === 'print'} onClick={print}>
                <Printer className="mr-1.5 h-4 w-4" />
                Print
              </Button>
              <Button loading={busy === 'download'} onClick={download}>
                <Download className="mr-1.5 h-4 w-4" />
                Download PDF
              </Button>
            </div>
          </>
        )}
      </Modal>

      <Modal open={confirmGenerate} title="Generate draft payslips" onClose={() => !generating && setConfirmGenerate(false)}>
        {selectedPeriod && (
          <>
            <p className="text-sm text-gray-600">
              Make a draft payslip for every employee in the period {formatDate(selectedPeriod.period_start)} to{' '}
              {formatDate(selectedPeriod.period_end)} ({selectedPeriod.status}). Employees on hold are skipped. A draft
              that already exists is made again from the latest figures. Drafts are only visible to Payroll and Admin
              until the period is released.
            </p>
            <div className="mt-6 flex justify-end gap-2">
              <Button variant="secondary" disabled={generating} onClick={() => setConfirmGenerate(false)}>
                Cancel
              </Button>
              <Button loading={generating} onClick={generate}>
                Generate
              </Button>
            </div>
          </>
        )}
      </Modal>
    </div>
  );
}