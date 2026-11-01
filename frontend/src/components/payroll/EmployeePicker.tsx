import { useEffect, useState } from 'react';
import { useDebounce } from '../../hooks/useDebounce';
import { payProfileService } from '../../services/payProfileService';
import type { PayProfileRow } from '../../types/payProfile';

interface Props {
  value: { id: number; label: string } | null;
  onChange: (value: { id: number; label: string } | null) => void;
  error?: string;
}

/** Search an employee by name or employee ID (uses the Pay Profiles list). */
export default function EmployeePicker({ value, onChange, error }: Props) {
  const [search, setSearch] = useState('');
  const debounced = useDebounce(search);
  const [results, setResults] = useState<PayProfileRow[]>([]);

  useEffect(() => {
    if (!debounced.trim()) return;
    let cancelled = false;
    payProfileService
      .list({ search: debounced, per_page: 8 })
      .then((res) => {
        if (!cancelled) setResults(res.data.profiles.data);
      })
      .catch(() => {
        if (!cancelled) setResults([]);
      });
    return () => {
      cancelled = true;
    };
  }, [debounced]);

  if (value) {
    return (
      <div className="flex items-center justify-between rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">
        <span className="font-medium text-gray-900">{value.label}</span>
        <button type="button" className="text-xs text-red-700 hover:underline" onClick={() => onChange(null)}>
          Change
        </button>
      </div>
    );
  }

  return (
    <div>
      <input
        className="input"
        placeholder="Search name or employee ID"
        value={search}
        onChange={(e) => setSearch(e.target.value)}
      />
      {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
      {debounced.trim() !== '' && results.length > 0 && (
        <ul className="mt-1 max-h-48 overflow-y-auto rounded-lg border border-gray-200 bg-white text-sm shadow-sm">
          {results.map((r) => (
            <li key={r.employee_id}>
              <button
                type="button"
                className="w-full px-3 py-2 text-left hover:bg-gray-50"
                onClick={() => onChange({ id: r.employee_id, label: `${r.full_name} (${r.employment_id})` })}
              >
                <span className="font-medium text-gray-900">{r.full_name}</span>
                <span className="text-gray-500"> {r.employment_id}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}