import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { PersonnelFile, PersonnelFileType } from '../../types/admin/personnel';
import type {
  EmployeeOwnRecord,
  EmployeePersonnelFile,
  EmployeePersonnelPayload,
} from '../../types/employee/personnel';

// Employee: the signed-in Employee's OWN 201 file.
// Record: contact number, address and emergency contact can be edited.
// Documents: add any; edit / replace / remove only certification, training certificates,
// academic TOR / diploma and medical certificate. Contracts and government IDs need HR.
export const personnelFileService = {
  // Own record + current documents (each with its version history)
  mine: async () => (await api.get<ApiResponse<EmployeePersonnelFile>>('/employee/personnel-201-file')).data,

  // PUT /employee/personnel-201-file
  update: async (payload: EmployeePersonnelPayload) =>
    (await api.put<ApiResponse<EmployeeOwnRecord>>('/employee/personnel-201-file', payload)).data,

  // POST /employee/personnel-201-file: adds a document to your own 201 file
  upload: async (payload: { file_type: PersonnelFileType; file_name: string; file: File }) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    if (payload.file_name.trim()) form.append('file_name', payload.file_name.trim());
    form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>('/employee/personnel-201-file', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // POST /employee/personnel-201-file/{id}: file is optional (without it only the details change).
  // With a file, the old file is kept as version history.
  replace: async (id: number, payload: { file_type: PersonnelFileType; file_name: string; file: File | null }) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    form.append('file_name', payload.file_name.trim());
    if (payload.file) form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>(`/employee/personnel-201-file/${id}`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // Remove (archive) with a required reason
  remove: async (id: number, reason: string) =>
    (await api.delete<ApiResponse<null>>(`/employee/personnel-201-file/${id}`, { data: { reason } })).data,

  // Only your own documents (current files and older versions)
  download: async (id: number) =>
    (await api.get<Blob>(`/employee/personnel-201-file/${id}/download`, { responseType: 'blob' })).data,
};