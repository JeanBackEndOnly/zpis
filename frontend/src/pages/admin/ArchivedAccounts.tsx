import { ChevronLeft, ChevronRight, RotateCcw, Search } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import Badge from '../../components/Badge/Badge';
import Button from '../../components/Button/Button';
import Modal from '../../components/Modal/Modal';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { formatDate } from '../../lib/dateRange';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { archivedAccountService, type ArchivedAccount } from '../../services/admin/archivedAccountService';
import type { PaginatedResponse } from '../../types/api';

const roleOptions = [
  { value: 'admin', label: 'Admin' },
  { value: 'hr', label: 'HR' },
  { value: 'payroll', label: 'Payroll' },
  { value: 'head', label: 'Head' },
  { value: 'employee', label: 'Employee' },
];

const roleLabel = (role: string) => roleOptions.find((o) => o.value === role)?.label ?? role;

export default function ArchivedAccounts() {
  const toast = useToast();

  const [data, setData] = useState<PaginatedResponse<ArchivedAccount> | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [role, setRole] = useState('');
  const [loading, setLoading] = useState(true);

  const [restoring, setRestoring] = useState<ArchivedAccount | null>(null);
  const [restoreLoading, setRestoreLoading] = useState(false);
  const [restoreError, setRestoreError] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await archivedAccountService.list({
        page,
        search: debouncedSearch || undefined,
        user_role: role || undefined,
      });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [page, debouncedSearch, role, toast]);

  useEffect(() => {
    load();
  }, [load]);

  async function confirmRestore() {
    if (!restoring) return;
    setRestoreLoading(true);
    setRestoreError('');
    try {
      const res = await archivedAccountService.restore(restoring.id);
      toast.success(res.message);
      setRestoring(null);
      // If the last row on a page was restored, go back one page
      if (data && data.data.length === 1 && page > 1) setPage((p) => p - 1);
      else load();
    } catch (err) {
      setRestoreError(getErrorMessage(err));
    } finally {
      setRestoreLoading(false);
    }
  }

  return (
    <div>
      <div className="mb-6">
        <h2 className="text-2xl font-semibold tracking-tight">Archived Accounts</h2>
        <p className="text-sm text-gray-500">
          Archived accounts cannot log in, but their records are kept. {data ? `${data.total} total` : ''}
        </p>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-center gap-3 border-b border-gray-100 p-4">
          <div className="relative w-full max-w-xs flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <input
              className="input pl-9"
              placeholder="Search archived accounts"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </div>
          <select
            aria-label="Roles"
            className="input w-auto min-w-36"
            value={role}
            onChange={(e) => {
              setRole(e.target.value);
              setPage(1);
            }}
          >
            <option value="">All roles</option>
            {roleOptions.map((o) => (
              <option key={o.value} value={o.value}>{o.label}</option>
            ))}
          </select>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                <th className="px-4 py-3">Account</th>
                <th className="px-4 py-3">Role</th>
                <th className="px-4 py-3">Archived</th>
                <th className="w-24 px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={4} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((account) => (
                  <tr key={account.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <p className="font-medium text-gray-900">{account.full_name}</p>
                      <p className="text-xs text-gray-500">{account.email}</p>
                    </td>
                    <td className="px-4 py-3"><Badge>{roleLabel(account.user_role)}</Badge></td>
                    <td className="whitespace-nowrap px-4 py-3 text-gray-600">{formatDate(account.deleted_at)}</td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end">
                        <button
                          type="button"
                          title="Restore"
                          aria-label="Restore"
                          onClick={() => {
                            setRestoring(account);
                            setRestoreError('');
                          }}
                          className="rounded-lg p-2 text-gray-400 transition hover:bg-red-50 hover:text-red-600"
                        >
                          <RotateCcw className="h-4 w-4" />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              ) : (
                <tr><td colSpan={4} className="px-4 py-10 text-center text-gray-400">No archived accounts.</td></tr>
              )}
            </tbody>
          </table>
        </div>

        {data && data.last_page > 1 && (
          <div className="flex items-center justify-between border-t border-gray-100 px-4 py-3 text-sm text-gray-500">
            <span>Page {data.current_page} of {data.last_page}</span>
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

      <Modal open={restoring !== null} title="Restore account" onClose={() => setRestoring(null)}>
        <p className="text-sm text-gray-600">
          Restore <span className="font-semibold text-gray-900">{restoring?.full_name}</span>? They will be able to log in
          again with their previous role and status.
        </p>
        {restoreError && <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{restoreError}</p>}
        <div className="mt-6 flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setRestoring(null)}>Cancel</Button>
          <Button onClick={confirmRestore} loading={restoreLoading}>
            <RotateCcw className="h-4 w-4" />
            Restore
          </Button>
        </div>
      </Modal>
    </div>
  );
}