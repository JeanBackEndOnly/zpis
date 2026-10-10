import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { ScheduleBatch } from '../../types/admin/scheduleBatch';

export interface ScheduleBatchParams {
  page?: number;
  status?: string;
  override?: 1; // admin only: requests the admin may review (HR's own schedules)
  department_id?: number | string;
}

// prefix: "admin" -> /admin/schedule-batches, "hr" -> /hr/schedule-batches
export function createScheduleBatchService(prefix: 'admin' | 'hr') {
  const base = `/${prefix}/schedule-batches`;

  return {
    list: async (params: ScheduleBatchParams = {}) =>
      (await api.get<ApiResponse<PaginatedResponse<ScheduleBatch>>>(base, { params })).data,

    get: async (id: number) => (await api.get<ApiResponse<ScheduleBatch>>(`${base}/${id}`)).data,

    approve: async (id: number, remark?: string) =>
      (await api.put<ApiResponse<ScheduleBatch>>(`${base}/${id}/approve`, { remark: remark || null })).data,

    // The remark is required
    reject: async (id: number, remark: string) =>
      (await api.put<ApiResponse<ScheduleBatch>>(`${base}/${id}/reject`, { remark })).data,
  };
}

export type ScheduleBatchService = ReturnType<typeof createScheduleBatchService>;

export const scheduleBatchService = createScheduleBatchService('admin');