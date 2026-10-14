import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  PersonnelEmployee,
  PersonnelEmployeeFiles,
  PersonnelFile,
  PersonnelFileType,
} from '../../types/admin/personnel';

export interface PersonnelFileUpload {
  file_type: PersonnelFileType;
  file_name: string;
  file: File;
}

// HR: the 201 files of Employee, Head and Payroll staff, and HR's own (never the admin's)
export const personnelFileService = {
  employees: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<PersonnelEmployee>>>('/hr/personnel-201-files', { params })).data,

  // The signed-in HR user's own employee record (id = employee_information id)
  mine: async () =>
    (await api.get<ApiResponse<{ id: number }>>('/hr/personnel-201-files/me')).data,

  // One employee and the current documents in their 201 file
  get: async (employeeId: number) =>
    (await api.get<ApiResponse<Omit<PersonnelEmployeeFiles, 'removed'>>>(`/hr/personnel-201-files/employee/${employeeId}`)).data,

  upload: async (employeeId: number, payload: PersonnelFileUpload) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    if (payload.file_name.trim()) form.append('file_name', payload.file_name.trim());
    form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>(`/hr/personnel-201-files/employee/${employeeId}`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // file is optional: without it only the details change.
  // With a file, the old file is kept as version history.
  update: async (id: number, payload: { file_type: PersonnelFileType; file_name: string; file: File | null }) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    form.append('file_name', payload.file_name.trim());
    if (payload.file) form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>(`/hr/personnel-201-files/${id}`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // Works for current documents and older versions
  download: async (id: number) =>
    (await api.get<Blob>(`/hr/personnel-201-files/${id}/download`, { responseType: 'blob' })).data,

  // Remove (archive) with a required reason
  remove: async (id: number, reason: string) =>
    (await api.delete<ApiResponse<null>>(`/hr/personnel-201-files/${id}`, { data: { reason } })).data,
};