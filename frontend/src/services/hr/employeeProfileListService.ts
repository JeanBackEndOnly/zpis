import api from '../../lib/axios';
import type { Employee } from '../../types/admin/employee';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { ListParams } from '../admin/crudService';

// HR: list for the Employee Profiles page. Unlike the accounts list, this includes
// every role (Admin and HR too) because their employment information must be kept.
export const hrEmployeeProfileListService = {
  list: async (params: ListParams = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<Employee>>>('/hr/employees', { params })).data,
};