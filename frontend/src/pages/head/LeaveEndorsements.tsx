import { BadgeCheck, ChevronLeft, ChevronRight, Eye, Search } from 'lucide-react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import Button from '../../components/Button/Button';
import LeaveStatusBadge from '../../components/leave/LeaveStatusBadge';
import Modal from '../../components/Modal/Modal';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { formatLongDate, fullName, leaveTypeText, summarizeDates } from '../../lib/leave';
import { headLeaveEndorsementService } from '../../services/head/leaveEndorsementService';
import type { PaginatedResponse } from '../../types/api';
import type { EndorsementCounts, EndorsementFilter, LeaveRequest } from '../../types/leave';

const tabs: { key: EndorsementFilter; label: string }[] = [
  { key: 'to_endorse', label: 'To endorse' },
  { key: 'endorsed', label: 'Endorsed' },
  { key: 'all', label: 'All' },
];

function Item({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-gray-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{children}</dd>
    </div>
  );
}

function EndorsementChip({ leave }: { leave: LeaveRequest }) {
  if (leave.endorsed_by) {
    return (
      <span className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-600/20">
        <BadgeCheck className="h-3.5 w-3.5" />
        Endorsed
      </span>
    );
  }
  return <span className="text-xs text-gray-400">Not endorsed</span>;
}

/**
 * Head panel > Leave Management > Endorse Leave (optional in the Role-Permission Matrix)
 * - Lists leave requests of the department / unit this Head heads (never the Head's own).
 * - Endorse is a recommendation to HR. It does not approve the leave: HR still decides.
 * - Only pending requests can be endorsed, once.
 */
export default function HeadLeaveEndorsements() {
  const toast = useToast();

  const [data, setData] = useState<PaginatedResponse<LeaveRequest> | null>(null);
  const [counts, setCounts] = useState<EndorsementCounts | null>(null);
  const [tab, setTab] = useState<EndorsementFilter>('to_endorse');
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);

  const [viewing, setViewing] = useState<LeaveRequest | null>(null);
  const [remark, setRemark] = useState('');
  const [endorsing, setEndorsing] = useState(false);
  const [endorseError, setEndorseError] = useState('');

  // Wait a moment after typing before searching
  useEffect(() => {
    const timer = setTimeout(() => {
      setSearch(searchInput.trim());
      setPage(1);
    }, 400);
    return () => clearTimeout(timer);
  }, [searchInput]);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await headLeaveEndorsementService.list({
        page,
        endorsement: tab,
        search: search || undefined,
      });
      setData(res.data);
      setCounts(res.counts);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, tab, search, toast]);

  useEffect(() => {
    load();
  }, [load]);

  function openRequest(leave: LeaveRequest) {
    setViewing(leave);
    setRemark('');
    setEndorseError('');
  }

  async function handleEndorse() {
    if (!viewing) return;
    setEndorsing(true);
    setEndorseError('');
    try {
      const res = await headLeaveEndorsementService.endorse(viewing.id, remark.trim());
      toast.success(res.message);
      setViewing(null);
      setRemark('');
      if (tab === 'to_endorse' && data && data.data.length === 1 && page > 1) setPage((p) => p - 1);
      else load();
    } catch (err) {
      setEndorseError(getErrorMessage(err));
    } finally {
      setEndorsing(false);
    }
  }

  const info = viewing?.employee_information;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Endorse Leave</h2>
        <p className="text-sm text-gray-500">
          {counts ? `${counts.to_endorse} waiting for your endorsement` : 'Loading...'} · Endorsing is a recommendation
          to HR. HR still approves or disapproves.
        </p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 p-4">
          <div className="flex flex-wrap gap-2">
            {tabs.map((t) => (
              <button
                key={t.key}
                type="button"
                onClick={() => {
                  setTab(t.key);
                  setPage(1);
                }}
                className={`rounded-full px-3 py-1.5 text-sm font-medium transition ${
                  tab === t.key ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                }`}
              >
                {t.label}
                {counts ? ` (${counts[t.key]})` : ''}
              </button>
            ))}
          </div>
          <div className="relative w-full sm:w-64">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <input
              type="search"
              className="input pl-9"
              placeholder="Search name or employee ID"
              value={searchInput}
              onChange={(e) => setSearchInput(e.target.value)}
            />
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Employee</th>
                <th className="px-4 py-3">Leave</th>
                <th className="px-4 py-3">Date(s)</th>
                <th className="px-4 py-3">Days</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Endorsement</th>
                <th className="w-16 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-10 text-center text-gray-400">
                    Loading...
                  </td>
                </tr>
              ) : data?.data.length ? (
                data.data.map((leave) => (
                  <tr key={leave.id} className="border-t border-gray-100 align-top transition hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <p className="font-medium">{fullName(leave.employee_information?.user)}</p>
                      <p className="text-xs text-gray-500">
                        {leave.employee_information?.employment_id ?? '—'}
                        {leave.employee_information?.unit_section
                          ? ` · ${leave.employee_information.unit_section.unit_section_name}`
                          : leave.employee_information?.department
                            ? ` · ${leave.employee_information.department.department_name}`
                            : ''}
                      </p>
                    </td>
                    <td className="px-4 py-3">
                      <p className="font-medium">{leaveTypeText(leave)}</p>
                      <p className="max-w-xs truncate text-xs text-gray-500">{leave.purpose}</p>
                    </td>
                    <td className="px-4 py-3 text-gray-600">
                      {summarizeDates(leave.leave_dates.map((d) => d.leave_date))}
                    </td>
                    <td className="px-4 py-3 text-gray-600">{leave.number_of_days}</td>
                    <td className="px-4 py-3">
                      <LeaveStatusBadge status={leave.leave_status} />
                    </td>
                    <td className="px-4 py-3">
                      <EndorsementChip leave={leave} />
                    </td>
                    <td className="px-4 py-3 text-right">
                      <button
                        type="button"
                        title={leave.can_endorse ? 'Review and endorse' : 'View request'}
                        aria-label={leave.can_endorse ? 'Review and endorse' : 'View request'}
                        onClick={() => openRequest(leave)}
                        className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                      >
                        <Eye className="h-4 w-4" />
                      </button>
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={7} className="px-4 py-12 text-center text-gray-400">
                    {search
                      ? 'No requests match your search.'
                      : tab === 'to_endorse'
                        ? 'Nothing is waiting for your endorsement.'
                        : tab === 'endorsed'
                          ? "You haven't endorsed any request yet."
                          : 'No leave requests from the department or unit you head.'}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {data && data.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>
              Page {data.current_page} of {data.last_page}
            </span>
            <div className="flex gap-2">
              <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                <ChevronLeft className="h-4 w-4" />
                Prev
              </Button>
              <Button variant="secondary" disabled={page >= data.last_page} onClick={() => setPage((p) => p + 1)}>
                Next
                <ChevronRight className="h-4 w-4" />
              </Button>
            </div>
          </div>
        )}
      </div>

      <Modal open={viewing !== null} title="Leave request" size="lg" onClose={() => setViewing(null)}>
        {viewing && (
          <div>
            <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
              <div className="min-w-0">
                <p className="font-semibold [overflow-wrap:anywhere]">{fullName(info?.user)}</p>
                <p className="text-sm text-gray-500">
                  {info?.employment_id ?? '—'} · {info?.department?.department_name ?? '—'}
                  {info?.unit_section ? ` · ${info.unit_section.unit_section_name}` : ''}
                </p>
              </div>
              <LeaveStatusBadge status={viewing.leave_status} />
            </div>

            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Item label="Leave applied for">{leaveTypeText(viewing)}</Item>
              <Item label="Requested on">{formatDate(viewing.request_date)}</Item>
              <div className="sm:col-span-2">
                <Item label="Course / purpose">{viewing.purpose}</Item>
              </div>
              <Item label="No. of days">{viewing.number_of_days}</Item>
              <Item label="Contact no. while on leave">{viewing.contact}</Item>
            </dl>

            <div className="mt-5">
              <p className="mb-2 text-xs text-gray-500">Inclusive dates</p>
              <div className="flex flex-wrap gap-2">
                {viewing.leave_dates.map((d) => (
                  <span key={d.id} className="rounded-full bg-red-50 px-3 py-1 text-xs font-medium text-red-700">
                    {formatLongDate(d.leave_date)}
                  </span>
                ))}
              </div>
            </div>

            {viewing.endorsed_by && (
              <div className="mt-5 rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-800">
                <p className="font-medium">
                  Endorsed by {viewing.endorser ? `${viewing.endorser.first_name} ${viewing.endorser.last_name}` : 'a Head'}
                  {viewing.endorsed_at ? ` · ${formatDate(viewing.endorsed_at)}` : ''}
                </p>
                {viewing.endorse_remark && <p className="mt-0.5 [overflow-wrap:anywhere]">{viewing.endorse_remark}</p>}
              </div>
            )}

            {viewing.review_remark && (
              <div className="mt-5">
                <p className="text-xs text-gray-500">HR remark</p>
                <p className="mt-0.5 text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">
                  {viewing.review_remark}
                </p>
              </div>
            )}

            {viewing.can_endorse && (
              <div className="mt-6">
                <label className="block text-sm font-medium text-gray-700" htmlFor="endorse-remark">
                  Remark <span className="font-normal text-gray-400">(optional)</span>
                </label>
                <textarea
                  id="endorse-remark"
                  className="input mt-1"
                  rows={3}
                  maxLength={255}
                  placeholder="Anything HR should know about this request"
                  value={remark}
                  onChange={(e) => setRemark(e.target.value)}
                />
                <p className="mt-1 text-xs text-gray-500">
                  Endorsing recommends this request to HR. It does not approve the leave.
                </p>
              </div>
            )}

            {!viewing.can_endorse && !viewing.endorsed_by && viewing.leave_status !== 'pending' && (
              <p className="mt-5 text-sm text-gray-500">Only pending requests can be endorsed.</p>
            )}

            {endorseError && (
              <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{endorseError}</p>
            )}

            <div className="mt-6 flex flex-wrap justify-end gap-2">
              <Button variant="secondary" onClick={() => setViewing(null)}>
                Close
              </Button>
              {viewing.can_endorse && (
                <Button variant="success" onClick={handleEndorse} loading={endorsing}>
                  <BadgeCheck className="h-4 w-4" />
                  Endorse to HR
                </Button>
              )}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}