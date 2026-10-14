import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { PersonnelEmployee, PersonnelFile, PersonnelFileType } from '../../types/admin/personnel';

// GET /head/personnel-201-file
export interface HeadPersonnelFiles {
  employee: PersonnelEmployee;
  files: PersonnelFile[];
}

export interface HeadPersonnelFileUpload {
  file_type: PersonnelFileType;
  file_name: string;
  file: File;
}

// Head: the signed-in Head's OWN 201 file.
// Add any document; edit / replace / remove only certification, training certificates,
// academic TOR / diploma and medical certificate. Contracts and government IDs need HR.
export const personnelFileService = {
  // Own employee record + current documents (each with its version history)
  mine: async () => (await api.get<ApiResponse<HeadPersonnelFiles>>('/head/personnel-201-file')).data,

  // POST /head/personnel-201-file: adds a document to your own 201 file
  upload: async (payload: HeadPersonnelFileUpload) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    if (payload.file_name.trim()) form.append('file_name', payload.file_name.trim());
    form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>('/head/personnel-201-file', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // POST /head/personnel-201-file/{id}: file is optional (without it only the details change).
  // With a file, the old file is kept as version history.
  replace: async (id: number, payload: { file_type: PersonnelFileType; file_name: string; file: File | null }) => {
    const form = new FormData();
    form.append('file_type', payload.file_type);
    form.append('file_name', payload.file_name.trim());
    if (payload.file) form.append('file', payload.file);

    return (
      await api.post<ApiResponse<PersonnelFile>>(`/head/personnel-201-file/${id}`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    ).data;
  },

  // Remove (archive) with a required reason
  remove: async (id: number, reason: string) =>
    (await api.delete<ApiResponse<null>>(`/head/personnel-201-file/${id}`, { data: { reason } })).data,

  // Works for current documents and older versions of your own documents
  download: async (id: number) =>
    (await api.get<Blob>(`/head/personnel-201-file/${id}/download`, { responseType: 'blob' })).data,
};