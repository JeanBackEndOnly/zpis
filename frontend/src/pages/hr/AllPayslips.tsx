import { ChevronLeft, ChevronRight, Download, Eye, Printer, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import PayslipDocument from '../../components/payslip/PayslipDocument';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import { printBlob, saveBlob } from '../../lib/pdfFile';
import { hrPayslipService } from '../../services/hr/payslipService';
import type { PaginatedResponse } from '../../types/api';
import type { AllPayslipDetail, AllPayslipOptions, AllPayslipRow } from '../../types/payslip';

const PER_PAGE = 15;

// All Payslips for HR (payroll step H2). Search any employee's RELEASED payslip, open, download and print.
// Draft payslips stay with Payroll and Admin. Every view is logged with who opened whose payslip.
export default function AllPayslips() {
  const toast = useToast();

  const [options, setOptions] = useState<AllPayslipOptions>({ periods: [], departments: [] });

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search.trim());
  const [department, setDepartment] = useState('');
  const [period, setPeriod] = useState('');
  const [page, setPage] = useState(1);

  const [data, setData] = useState<PaginatedResponse<AllPayslipRow> | null>(null);
  const [loading, setLoading] = useState(true);
  const requestId = useRef(0);

  const [opening, setOpening] = useState<number | null>(null);
  const [detail, setDetail] = useState<AllPayslipDetail | null>(null);
  const [busy, setBusy] = useState<'download' | 'print' | null>(null);

  // Filter choices (periods that have a released payslip, departments)
  useEffect(() => {
    hrPayslipService
      .options()
      .then((res) => setOptions(res.data))
      .catch((err) => toast.error(getErrorMessage(err)));
  }, [toast]);

  // The list. A late answer of an older request is ignored.
  useEffect(() => {
    const id = ++requestId.current;
    setLoading(true);

    hrPayslipService
      .list({
        search: debouncedSearch || undefined,
        department_id: department ? Number(department) : undefined,
        period_id: period ? Number(period) : undefined,
        page,
        per_page: PER_PAGE,
      })
      .then((res) => {
        if (id === requestId.current) setData(res.data);
      })
      .catch((err) => {
        if (id === requestId.current) toast.error(getErrorMessage(err));
      })
      .finally(() => {
        if (id === requestId.current) setLoading(false);
      });
  }, [debouncedSearch, department, period, page, toast]);

  async function open(id: number) {
    setOpening(id);
    try {
      const res = await hrPayslipService.show(id);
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
      saveBlob(await hrPayslipService.pdf(detail.id, true), fileName(detail));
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
      printBlob(await hrPayslipService.pdf(detail.id));
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(null);
    }
  }

  const rows = data?.data ?? [];
  const filtered = Boolean(debouncedSearch || department || period);
  const lastPage = data?.last_page ?? 1;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">All Payslips</h2>
        <p className="text-sm text-gray-500">
          Released payslips of every employee. Draft payslips stay with Payroll and Admin. Every payslip you open,
          download or print is recorded.
        </p>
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
                </option>
              ))}
            </select>
          </label>
        </div>

        {loading && !data ? (
          <p className="p-8 text-center text-sm text-gray-500">Loading payslips...</p>
        ) : rows.length === 0 ? (
          <p className="p-8 text-center text-sm text-gray-500">
            {filtered ? 'No released payslip matches your search.' : 'There is no released payslip yet.'}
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
    </div>
  );
}