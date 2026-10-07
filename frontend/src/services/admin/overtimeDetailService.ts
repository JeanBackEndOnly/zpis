import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { OvertimeListResponse, OvertimeRequest } from '../../types/overtime';

// Admin: view every overtime request (read only). Approve / disapprove / void belong to HR.
// Admin files and cancels their OWN overtime through overtimeRequestService, like any employee.
export const overtimeDetailService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<OvertimeListResponse>('/admin/overtime-details', { params })).data,

  get: async (id: number) =>
    (await api.get<ApiResponse<OvertimeRequest>>(`/admin/overtime-details/${id}`)).data,

  approve: async (id: number) =>
    (await api.put<ApiResponse<OvertimeRequest>>(`/admin/overtime-details/${id}/approve`)).data,

  disapprove: async (id: number, remark: string) =>
    (await api.put<ApiResponse<OvertimeRequest>>(`/admin/overtime-details/${id}/disapprove`, { remark })).data,

  // Cancel / void instead of delete (remark required)
  void: async (id: number, remark: string) =>
    (await api.put<ApiResponse<OvertimeRequest>>(`/admin/overtime-details/${id}/void`, { remark })).data,
};