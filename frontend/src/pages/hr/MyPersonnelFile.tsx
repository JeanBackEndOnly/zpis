import { useEffect, useState } from 'react';
import { Navigate } from 'react-router-dom';
import { getErrorMessage } from '../../lib/getErrorMessage';
import { personnelFileService } from '../../services/admin/personnelFileService';

// Opens the signed-in HR user's own 201 file (same page HR uses for any employee)
export default function HrMyPersonnelFile() {
  const [employeeId, setEmployeeId] = useState<number | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    personnelFileService
      .mine()
      .then((res) => setEmployeeId(res.data.id))
      .catch((err) => setError(getErrorMessage(err)));
  }, []);

  if (employeeId) return <Navigate to={`/hr/personnel-201-files/${employeeId}`} replace />;

  return (
    <div>
      <h2 className="text-2xl font-semibold tracking-tight">My 201 File</h2>
      {error ? (
        <p className="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>
      ) : (
        <p className="mt-3 text-sm text-gray-500">Loading...</p>
      )}
    </div>
  );
}