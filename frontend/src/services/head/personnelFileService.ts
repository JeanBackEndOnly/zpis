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

// Head: the signed-in Head's OWN 201 file (view, download and add; HR / Admin keep edit, replace and remove)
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

  // Works for current documents and older versions of your own documents
  download: async (id: number) =>
    (await api.get<Blob>(`/head/personnel-201-file/${id}/download`, { responseType: 'blob' })).data,
};