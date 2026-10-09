import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { Employee } from '../../types/admin/employee';

// Archived account = a user that was archived (soft deleted). The API adds "deleted_at".
export type ArchivedAccount = Employee & { deleted_at: string };

export const archivedAccountService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<ArchivedAccount>>>('/admin/archived-users', { params })).data,

  restore: async (id: number) =>
    (await api.put<ApiResponse<Employee>>(`/admin/archived-users/${id}/restore`)).data,
};