import { Download, Eye, Printer } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import PayslipDocument from '../../components/payslip/PayslipDocument';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { peso } from '../../lib/payProfile';
import { formatDate } from '../../lib/payrollPeriod';
import { printBlob, saveBlob } from '../../lib/pdfFile';
import { payslipService } from '../../services/payslipService';
import type { PayslipDetail, PayslipListData } from '../../types/payslip';

const months = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
];

// My Payslip (payroll step E1). One page for every role: your own released payslips only.
export default function MyPayslip() {
  const toast = useToast();

  const [year, setYear] = useState('');
  const [month, setMonth] = useState('');
  const [data, setData] = useState<PayslipListData | null>(null);
  const [loading, setLoading] = useState(true);

  const [opening, setOpening] = useState<number | null>(null);
  const [detail, setDetail] = useState<PayslipDetail | null>(null);
  const [busy, setBusy] = useState<'download' | 'print' | null>(null);

  const load = useCallback(async () => {
    try {
      const res = await payslipService.list({
        year: year ? Number(year) : undefined,
        month: month ? Number(month) : undefined,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [year, month, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function open(id: number) {
    setOpening(id);
    try {
      const res = await payslipService.show(id);
      setDetail(res.data);
      load(); // the "New" mark goes away after the first view
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setOpening(null);
    }
  }

  function fileName(d: PayslipDetail) {
    return `payslip-${d.data.period.start}-to-${d.data.period.end}.pdf`;
  }

  async function download() {
    if (!detail) return;
    setBusy('download');
    try {
      saveBlob(await payslipService.pdf(detail.id, true), fileName(detail));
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
      printBlob(await payslipService.pdf(detail.id));
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setBusy(null);
    }
  }

  const rows = data?.payslips ?? [];

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Payslip</h2>
        <p className="text-sm text-gray-500">
          Your payslips appear here once the payroll of a period is released. Opening, downloading and printing are
          recorded.
        </p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="text-xs text-gray-500">
            Year
            <select
              className="input mt-1"
              value={year}
              onChange={(e) => {
                setYear(e.target.value);
                setLoading(true);
              }}
            >
              <option value="">All years</option>
              {(data?.years ?? []).map((y) => (
                <option key={y} value={y}>
                  {y}
                </option>
              ))}
            </select>
          </label>
          <label className="text-xs text-gray-500">
            Month
            <select
              className="input mt-1"
              value={month}
              onChange={(e) => {
                setMonth(e.target.value);
                setLoading(true);
              }}
            >
              <option value="">All months</option>
              {months.map((m, i) => (
                <option key={m} value={i + 1}>
                  {m}
                </option>
              ))}
            </select>
          </label>
        </div>

        {loading ? (
          <p className="p-8 text-center text-sm text-gray-500">Loading your payslips...</p>
        ) : rows.length === 0 ? (
          <p className="p-8 text-center text-sm text-gray-500">
            {year || month ? 'No payslip for this year or month.' : 'You have no released payslip yet.'}
          </p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                <tr>
                  <th className="px-4 py-3 font-medium">Period</th>
                  <th className="px-4 py-3 font-medium">Pay date</th>
                  <th className="px-4 py-3 text-right font-medium">Gross pay</th>
                  <th className="px-4 py-3 text-right font-medium">Net pay</th>
                  <th className="px-4 py-3" />
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <tr key={r.id} className="border-t border-gray-100">
                    <td className="px-4 py-3">
                      <span className="font-medium">
                        {formatDate(r.period_start)} to {formatDate(r.period_end)}
                      </span>
                      {r.is_new && (
                        <span className="ml-2 rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-600/20">
                          New
                        </span>
                      )}
                    </td>
                    <td className="px-4 py-3 text-gray-600">{r.pay_date ? formatDate(r.pay_date) : '—'}</td>
                    <td className="px-4 py-3 text-right text-gray-600">{peso(r.gross)}</td>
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