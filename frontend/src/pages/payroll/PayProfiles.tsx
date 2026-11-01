import { AlertTriangle, CheckCircle2, Search, Users } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { frequencyLabels, methodLabels, peso, salaryTypeLabels } from '../../lib/payProfile';
import { payProfileService } from '../../services/payProfileService';
import type { PayProfileListData, ProfileStatus, PaymentMethod } from '../../types/payProfile';

function StatusPill({ status, count }: { status: ProfileStatus; count: number }) {
  return status === 'complete' ? (
    <span className="inline-flex items-center gap-1 rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20">
      <CheckCircle2 className="h-3.5 w-3.5" />
      Complete
    </span>
  ) : (
    <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20">
      <AlertTriangle className="h-3.5 w-3.5" />
      {count} missing
    </span>
  );
}

function SummaryCard({
  label,
  value,
  tone,
  active,
  onClick,
}: {
  label: string;
  value: number;
  tone: string;
  active: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={`rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:bg-gray-50 ${
        active ? 'border-red-300 ring-2 ring-red-100' : 'border-gray-200'
      }`}
    >
      <div className="text-xs font-medium text-gray-500">{label}</div>
      <div className={`mt-1 text-2xl font-semibold ${tone}`}>{value}</div>
    </button>
  );
}

export default function PayProfiles() {
  const toast = useToast();

  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [departmentId, setDepartmentId] = useState('');
  const [status, setStatus] = useState<ProfileStatus | ''>('');
  const [method, setMethod] = useState<PaymentMethod | ''>('');
  const [page, setPage] = useState(1);

  const [data, setData] = useState<PayProfileListData | null>(null);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    try {
      const res = await payProfileService.list({
        search: debouncedSearch || undefined,
        department_id: departmentId || undefined,
        status: status || undefined,
        payment_method: method || undefined,
        page,
        per_page: 15,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [debouncedSearch, departmentId, status, method, page, toast]);

  useEffect(() => {
    load();
  }, [load]);

  const rows = data?.profiles.data ?? [];
  const lastPage = data?.profiles.last_page ?? 1;

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Pay Profiles and Rates</h2>
        <p className="text-sm text-gray-500">
          How each employee is paid, their current rate, and what is still missing before payroll can run. Salary
          changes are made by HR or Admin in the employee profile.
        </p>
      </div>

      {data && (
        <div className="mb-4 grid gap-3 sm:grid-cols-3">
          <SummaryCard
            label="All employees"
            value={data.summary.total}
            tone="text-gray-900"
            active={status === ''}
            onClick={() => {
              setStatus('');
              setPage(1);
            }}
          />
          <SummaryCard
            label="Complete"
            value={data.summary.complete}
            tone="text-green-700"
            active={status === 'complete'}
            onClick={() => {
              setStatus('complete');
              setPage(1);
            }}
          />
          <SummaryCard
            label="Missing information"
            value={data.summary.incomplete}
            tone="text-amber-700"
            active={status === 'incomplete'}
            onClick={() => {
              setStatus('incomplete');
              setPage(1);
            }}
          />
        </div>
      )}

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-end gap-3 border-b border-gray-100 p-4">
          <label className="min-w-56 flex-1 text-xs text-gray-500">
            Search
            <div className="relative mt-1">
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
              <input
                className="input pl-9"
                placeholder="Name or employee ID"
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
              className="input mt-1 w-auto min-w-44"
              value={departmentId}
              onChange={(e) => {
                setDepartmentId(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All departments</option>
              {data?.departments.map((d) => (
                <option key={d.id} value={d.id}>{d.department_name}</option>
              ))}
            </select>
          </label>

          <label className="text-xs text-gray-500">
            Payment method
            <select
              className="input mt-1 w-auto min-w-40"
              value={method}
              onChange={(e) => {
                setMethod(e.target.value as PaymentMethod | '');
                setPage(1);
              }}
            >
              <option value="">All methods</option>
              {data?.options.payment_methods.map((m) => (
                <option key={m.value} value={m.value}>{m.label}</option>
              ))}
            </select>
          </label>

          <label className="text-xs text-gray-500">
            Status
            <select
              className="input mt-1 w-auto min-w-40"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value as ProfileStatus | '');
                setPage(1);
              }}
            >
              <option value="">All</option>
              <option value="complete">Complete</option>
              <option value="incomplete">Missing information</option>
            </select>
          </label>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Employee</th>
                <th className="px-4 py-3">Department</th>
                <th className="px-4 py-3">Salary</th>
                <th className="px-4 py-3">Daily / hourly rate</th>
                <th className="px-4 py-3">Paid</th>
                <th className="px-4 py-3">Profile</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={6} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : rows.length ? (
                rows.map((row) => (
                  <tr key={row.employee_id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <Link
                        to={`/payroll/pay-profiles/${row.employee_id}`}
                        className="font-medium text-gray-900 hover:text-red-700"
                      >
                        {row.full_name}
                      </Link>
                      <div className="text-xs text-gray-500">
                        {row.employment_id}
                        {row.position ? ` · ${row.position}` : ''}
                      </div>
                      {row.separation_date && (
                        <div className="text-xs text-gray-400">Separated {row.separation_date}</div>
                      )}
                    </td>
                    <td className="px-4 py-3 text-gray-600">
                      {row.department ?? '—'}
                      {row.unit_section && <div className="text-xs text-gray-400">{row.unit_section}</div>}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3">
                      {row.basic_salary ? (
                        <>
                          <div className="font-medium text-gray-900">{peso(row.basic_salary)}</div>
                          <div className="text-xs text-gray-500">
                            {row.salary_type ? salaryTypeLabels[row.salary_type] : ''}
                          </div>
                        </>
                      ) : (
                        <span className="text-gray-400">Not set</span>
                      )}
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                      <div>{peso(row.daily_rate)} / day</div>
                      <div className="text-xs text-gray-500">{peso(row.hourly_rate)} / hour</div>
                    </td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                      <div>{frequencyLabels[row.pay_frequency]}</div>
                      <div className="text-xs text-gray-500">{methodLabels[row.payment_method]}</div>
                    </td>
                    <td className="px-4 py-3" title={row.issues.join('\n')}>
                      <StatusPill status={row.status} count={row.issues.length} />
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={6} className="px-4 py-12 text-center text-gray-400">
                    <Users className="mx-auto mb-2 h-6 w-6" />
                    No employees match.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {data && lastPage > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>
              Page {data.profiles.current_page} of {lastPage} · {data.profiles.total} employees
            </span>
            <div className="flex gap-2">
              <button
                className="rounded-lg border border-gray-200 px-3 py-1.5 transition hover:bg-gray-50 disabled:opacity-50"
                disabled={page <= 1}
                onClick={() => setPage((p) => p - 1)}
              >
                Previous
              </button>
              <button
                className="rounded-lg border border-gray-200 px-3 py-1.5 transition hover:bg-gray-50 disabled:opacity-50"
                disabled={page >= lastPage}
                onClick={() => setPage((p) => p + 1)}
              >
                Next
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}