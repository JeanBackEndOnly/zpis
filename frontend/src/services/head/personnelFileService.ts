import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { PersonnelEmployee, PersonnelFile } from '../../types/admin/personnel';

// GET /head/personnel-201-file
export interface HeadPersonnelFiles {
  employee: PersonnelEmployee;
  files: PersonnelFile[];
}

// Head: the signed-in Head's OWN 201 file (view and download only)
export const personnelFileService = {
  // Own employee record + current documents (each with its version history)
  mine: async () => (await api.get<ApiResponse<HeadPersonnelFiles>>('/head/personnel-201-file')).data,

  // Works for current documents and older versions of your own documents
  download: async (id: number) =>
    (await api.get<Blob>(`/head/personnel-201-file/${id}/download`, { responseType: 'blob' })).data,
};