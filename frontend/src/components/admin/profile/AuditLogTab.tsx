import { useEffect, useState } from 'react';
import { getErrorMessage } from '../../../lib/getErrorMessage';
import { employeeProfileService } from '../../../services/admin/employeeProfileService';
import type { AuditLogEntry } from '../../../types/admin/employeeProfile';
import Badge from '../../Badge/Badge';
import Button from '../../Button/Button';

interface Props {
  userId: number;
  refreshKey: number; // changes after every save, which reloads the list
}

const fieldLabels: Record<string, string> = {
  first_name: 'First name',
  middle_name: 'Middle name',
  last_name: 'Last name',
  suffix: 'Suffix',
  contact: 'Contact number',
  sex: 'Sex',
  civil_status: 'Civil status',
  citizenship: 'Citizenship',
  religion: 'Religion',
  birthday: 'Birthday',
  birthPlace: 'Place of birth',
  department_id: 'Department',
  unit_section_id: 'Unit section',
  position_id: 'Position',
  employment_id: 'Employee ID',
  employment_status: 'Employment status',
  date_hired: 'Date hired',
  sss_no: 'SSS no.',
  philhealth_no: 'PhilHealth no.',
  pagibig_no: 'Pag-IBIG no.',
  tin_no: 'TIN no.',
  houseBlock: 'House / Block / Lot',
  street: 'Street',
  subdivision: 'Subdivision',
  barangay: 'Barangay',
  city_muntinlupa: 'City / Municipality',
  province: 'Province',
  zip_code: 'Zip code',
  basic_salary: 'Basic salary',
  salary_type: 'Salary type',
  date_effective: 'Effective date',
};

const leaveLabels: Record<string, string> = {
  vacation: 'Vacation leave',
  sick: 'Sick leave',
  special: 'Special leave',
  others: 'Other leave',
};

// "vacation_used" -> "Vacation leave: used"
function fieldLabel(key: string): string {
  if (fieldLabels[key]) return fieldLabels[key];
  const match = key.match(/^(vacation|sick|special|others)_(used|remaining)$/);
  if (match) return `${leaveLabels[match[1]]}: ${match[2]}`;
  return key.replace(/_/g, ' ');
}

const show = (value: string | null | undefined) => (value === null || value === undefined || value === '' ? '—' : value);

const roleLabel = (role: string | null) => (!role ? '' : role === 'hr' ? 'HR' : role.charAt(0).toUpperCase() + role.slice(1));

const actionLabel = (action: string) => action.charAt(0).toUpperCase() + action.slice(1);

export default function AuditLogTab({ userId, refreshKey }: Props) {
  const [logs, setLogs] = useState<AuditLogEntry[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    employeeProfileService
      .auditLogs(userId, page)
      .then((res) => {
        if (cancelled) return;
        setLogs(res.data.data);
        setLastPage(res.data.last_page);
        setError('');
      })
      .catch((err) => !cancelled && setError(getErrorMessage(err)))
      .finally(() => !cancelled && setLoading(false));
    return () => {
      cancelled = true;
    };
  }, [userId, page, refreshKey]);

  // A new save adds an entry at the top, so go back to the first page
  useEffect(() => {
    setPage(1);
  }, [refreshKey]);

  if (loading && logs.length === 0) return <p className="py-10 text-center text-gray-400">Loading...</p>;
  if (error) return <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>;
  if (logs.length === 0) {
    return <p className="py-10 text-center text-sm text-gray-400">No changes have been recorded for this employee yet.</p>;
  }

  return (
    <div>
      <ul className="space-y-4">
        {logs.map((log) => {
          const keys = Object.keys(log.new_values);
          const isCreate = log.action === 'created';

          return (
            <li key={log.id} className="rounded-xl border border-gray-200 p-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-medium text-gray-900">{log.section}</span>
                  <Badge>{actionLabel(log.action)}</Badge>
                  {log.is_override && (
                    <span className="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20">
                      Admin override
                    </span>
                  )}
                </div>
                <time className="text-xs text-gray-500" dateTime={log.created_at}>
                  {new Date(log.created_at).toLocaleString()}
                </time>
              </div>

              <p className="mt-1 text-sm text-gray-500">
                by <span className="font-medium text-gray-700">{log.actor_name}</span>
                {log.actor_role && ` (${roleLabel(log.actor_role)})`}
              </p>

              {log.reason && <p className="mt-2 text-sm text-gray-600">Reason: {log.reason}</p>}

              <div className="mt-3 overflow-x-auto">
                <table className="w-full min-w-[420px] text-left text-sm">
                  <thead>
                    <tr className="border-b border-gray-100 text-xs text-gray-500">
                      <th className="py-1.5 pr-3 font-medium">Field</th>
                      {!isCreate && <th className="py-1.5 pr-3 font-medium">Old value</th>}
                      <th className="py-1.5 font-medium">{isCreate ? 'Value' : 'New value'}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {keys.map((key) => (
                      <tr key={key} className="border-b border-gray-50 last:border-0">
                        <td className="py-1.5 pr-3 text-gray-600">{fieldLabel(key)}</td>
                        {!isCreate && <td className="py-1.5 pr-3 text-gray-500 line-through">{show(log.old_values[key])}</td>}
                        <td className="py-1.5 font-medium text-gray-900">{show(log.new_values[key])}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </li>
          );
        })}
      </ul>

      {lastPage > 1 && (
        <div className="mt-5 flex items-center justify-between">
          <Button variant="secondary" disabled={page <= 1 || loading} onClick={() => setPage((p) => p - 1)}>
            Previous
          </Button>
          <span className="text-sm text-gray-500">
            Page {page} of {lastPage}
          </span>
          <Button variant="secondary" disabled={page >= lastPage || loading} onClick={() => setPage((p) => p + 1)}>
            Next
          </Button>
        </div>
      )}
    </div>
  );
}