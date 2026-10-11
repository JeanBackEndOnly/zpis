import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type {
  EmployeeOwnRecord,
  EmployeePersonnelFile,
  EmployeePersonnelPayload,
} from '../../types/employee/personnel';

// Employee: the signed-in Employee's OWN 201 file.
// Edit: contact number, address and emergency contact only. Documents are view / download only.
export const personnelFileService = {
  // Own record + current documents
  mine: async () => (await api.get<ApiResponse<EmployeePersonnelFile>>('/employee/personnel-201-file')).data,

  // PUT /employee/personnel-201-file
  update: async (payload: EmployeePersonnelPayload) =>
    (await api.put<ApiResponse<EmployeeOwnRecord>>('/employee/personnel-201-file', payload)).data,

  // Only your own documents
  download: async (id: number) =>
    (await api.get<Blob>(`/employee/personnel-201-file/${id}/download`, { responseType: 'blob' })).data,
};