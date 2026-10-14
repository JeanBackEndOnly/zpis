import { useCallback, useEffect, useState } from 'react';
import OwnDocuments from '../../components/personnel/OwnDocuments';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { fullName, initials } from '../../lib/leave';
import { personnelFileService } from '../../services/head/personnelFileService';
import type { PersonnelEmployee, PersonnelFile } from '../../types/admin/personnel';

// Head > My 201 File: the Head's own documents.
// Add any document; edit / replace / remove only certification, training certificates,
// academic TOR / diploma and medical certificate. Contracts and government IDs need HR.
export default function MyPersonnelFile() {
  const [employee, setEmployee] = useState<PersonnelEmployee | null>(null);
  const [files, setFiles] = useState<PersonnelFile[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    try {
      const res = await personnelFileService.mine();
      setEmployee(res.data.employee);
      setFiles(res.data.files);
      setError('');
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  if (loading) return <p className="py-10 text-center text-gray-400">Loading...</p>;

  if (error || !employee) {
    return (
      <div>
        <h2 className="text-2xl font-semibold tracking-tight">My 201 File</h2>
        <p className="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
          {error || 'Your 201 file could not be found.'}
        </p>
      </div>
    );
  }

  return (
    <div className="overflow-x-clip">
      <OwnDocuments
        service={personnelFileService}
        files={files}
        onChanged={load}
        heading={
          <div className="flex min-w-0 items-center gap-4">
            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-red-100 text-sm font-semibold text-red-700">
              {initials(employee.user)}
            </div>
            <div className="min-w-0">
              <h2 className="truncate text-2xl font-semibold tracking-tight">My 201 File</h2>
              <p className="truncate text-sm text-gray-500">
                {fullName(employee.user)} · {employee.employment_id} · {employee.department?.department_name ?? '—'}
                {employee.unit_section ? ` · ${employee.unit_section.unit_section_name}` : ''}
                {employee.position ? ` · ${employee.position.position_title}` : ''}
              </p>
            </div>
          </div>
        }
      />
    </div>
  );
}