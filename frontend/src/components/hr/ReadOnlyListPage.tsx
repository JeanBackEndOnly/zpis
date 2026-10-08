import { ChevronLeft, ChevronRight, Eye, Search } from 'lucide-react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { useDebounce } from '../../hooks/useDebounce';
import { useToast } from '../../hooks/useToast';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { departmentService } from '../../services/admin/departmentService';
import type { ListParams } from '../../services/admin/crudService';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { Department } from '../../types/admin/organization';
import Button from '../Button/Button';

export interface ReadOnlyColumn<T> {
  label: string;
  render: (row: T) => ReactNode;
}

export interface ReadOnlyOption {
  value: string;
  label: string;
}

export interface ReadOnlyFilter {
  name: string; // query-string key sent to the API, e.g. "organization"
  label: string;
  options: ReadOnlyOption[];
}

interface Props<T> {
  title: string; // singular, e.g. "Department"
  plural: string; // plural, e.g. "Departments"
  description: string;
  service: { list: (params?: ListParams) => Promise<ApiResponse<PaginatedResponse<T>>> };
  columns: ReadOnlyColumn<T>[];
  filters?: ReadOnlyFilter[]; // fixed dropdown filters
  departmentFilter?: boolean; // adds a "Department" dropdown loaded from the API
}

/**
 * View-only list page for HR System Management (Role-Permission Matrix:
 * HR can only view Departments, Unit/Sections and Positions, for dropdowns).
 * There is no add, edit or archive action here on purpose.
 */
export default function ReadOnlyListPage<T extends { id: number }>({
  title,
  plural,
  description,
  service,
  columns,
  filters = [],
  departmentFilter = false,
}: Props<T>) {
  const [data, setData] = useState<PaginatedResponse<T> | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search);
  const [filterValues, setFilterValues] = useState<Record<string, string>>({});
  const [loading, setLoading] = useState(true);
  const [departments, setDepartments] = useState<Department[]>([]);
  const toast = useToast();

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const activeFilters = Object.fromEntries(Object.entries(filterValues).filter(([, v]) => v));
      const res = await service.list({ page, search: debouncedSearch || undefined, ...activeFilters });
      setData(res.data);
    } catch (err) {
      toast.error(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [service, page, debouncedSearch, filterValues, toast]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    if (!departmentFilter) return;
    departmentService
      .list({ per_page: 100 })
      .then((res) => setDepartments(res.data.data))
      .catch(() => setDepartments([]));
  }, [departmentFilter]);

  const allFilters: ReadOnlyFilter[] = departmentFilter
    ? [
        {
          name: 'department_id',
          label: 'Departments',
          options: departments.map((d) => ({ value: String(d.id), label: d.department_name })),
        },
        ...filters,
      ]
    : filters;

  const colSpan = columns.length;

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-semibold tracking-tight">{plural}</h2>
          <p className="text-sm text-gray-500">
            {data ? `${data.total} total` : 'Loading...'} · {description}
          </p>
        </div>
        <span className="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600">
          <Eye className="h-3.5 w-3.5" />
          View only
        </span>
      </div>

      <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div className="flex flex-wrap items-center gap-3 border-b border-gray-100 p-4">
          <div className="relative w-full max-w-xs flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <input
              className="input pl-9"
              placeholder={`Search ${plural.toLowerCase()}`}
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </div>
          {allFilters.map((filter) => (
            <select
              key={filter.name}
              aria-label={filter.label}
              className="input w-auto min-w-36"
              value={filterValues[filter.name] ?? ''}
              onChange={(e) => {
                setFilterValues((prev) => ({ ...prev, [filter.name]: e.target.value }));
                setPage(1);
              }}
            >
              <option value="">All {filter.label.toLowerCase()}</option>
              {filter.options.map((o) => (
                <option key={o.value} value={o.value}>{o.label}</option>
              ))}
            </select>
          ))}
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-gray-50 text-xs font-medium text-gray-500">
              <tr>
                {columns.map((c) => (
                  <th key={c.label} className="px-4 py-3">{c.label}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {loading ? (
                <tr><td colSpan={colSpan} className="px-4 py-10 text-center text-gray-400">Loading...</td></tr>
              ) : data?.data.length ? (
                data.data.map((row) => (
                  <tr key={row.id} className="border-t border-gray-100 transition hover:bg-gray-50">
                    {columns.map((c) => (
                      <td key={c.label} className="px-4 py-3">{c.render(row)}</td>
                    ))}
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={colSpan} className="px-4 py-10 text-center text-gray-400">
                    No {title.toLowerCase()} records found.
                  </td>
                </tr>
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
    </div>
  );
}