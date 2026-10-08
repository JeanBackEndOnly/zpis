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

// The HR panel (/hr/...) uses the HR endpoints, the admin panel uses the admin ones
const base = () => `${window.location.pathname.startsWith('/hr') ? '/hr' : '/admin'}/personnel-201-files`;

// Admin / HR: the 201 files of employees
export const personnelFileService = {
  employees: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<PersonnelEmployee>>>(base(), { params })).data,

  // The signed-in user's own employee record (id = employee_information id)
  mine: async () => (await api.get<ApiResponse<{ id: number }>>(`${base()}/me`)).data,

  get: async (employeeId: number) =>
    (await api.get<ApiResponse<PersonnelEmployeeFiles>>(`${base()}/employee/${employeeId}`)).data,

  upload: async (employeeId: number, payload: PersonnelFileUpload) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    if (payload.file_name.trim()) form.append('file_name', payload.file_name.trim());
    form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>(`${base()}/employee/${employeeId}`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // file is optional: without it the current file is kept
  update: async (id: number, payload: { file_type: PersonnelFileType; file_name: string; file: File | null }) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    form.append('file_name', payload.file_name.trim());
    if (payload.file) form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>(`${base()}/${id}`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  download: async (id: number) =>
    (await api.get<Blob>(`${base()}/${id}/download`, { responseType: 'blob' })).data,

  // HR must give a reason: the document is archived with who removed it and why
  remove: async (id: number, reason?: string) =>
    (await api.delete<ApiResponse<null>>(`${base()}/${id}`, reason ? { data: { reason } } : undefined)).data,
};