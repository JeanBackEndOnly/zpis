import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { ScheduleBatch } from '../../types/admin/scheduleBatch';

export interface ScheduleBatchParams {
  page?: number;
  status?: string;
  override?: 1; // only requests the admin may review (HR's own schedules)
  department_id?: number | string;
}

export const scheduleBatchService = {
  list: async (params: ScheduleBatchParams = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<ScheduleBatch>>>('/admin/schedule-batches', { params })).data,

  get: async (id: number) =>
    (await api.get<ApiResponse<ScheduleBatch>>(`/admin/schedule-batches/${id}`)).data,

  approve: async (id: number, remark?: string) =>
    (await api.put<ApiResponse<ScheduleBatch>>(`/admin/schedule-batches/${id}/approve`, { remark: remark || null })).data,

  // The remark is required
  reject: async (id: number, remark: string) =>
    (await api.put<ApiResponse<ScheduleBatch>>(`/admin/schedule-batches/${id}/reject`, { remark })).data,
};