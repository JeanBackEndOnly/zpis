import api from '../../lib/axios';
import type { Employee, EmployeePayload } from '../../types/admin/employee';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { ListParams } from '../admin/crudService';

const url = '/hr/users';

// HR: accounts management. HR can list, view, create and edit, but never archive.
export const hrAccountService = {
  list: async (params: ListParams = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<Employee>>>(url, { params })).data,

  get: async (id: number) => (await api.get<ApiResponse<Employee>>(`${url}/${id}`)).data,

  create: async (payload: EmployeePayload) =>
    (await api.post<ApiResponse<Employee>>(url, payload)).data,

  update: async (id: number, payload: EmployeePayload) =>
    (await api.put<ApiResponse<Employee>>(`${url}/${id}`, payload)).data,

  // HR has no archive permission; the page hides the button, this is only a safety net
  remove: async (): Promise<ApiResponse<null>> => {
    throw new Error('HR cannot archive accounts.');
  },
};