import api from '../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../types/api';
import type { OvertimePayload, OvertimeRequest } from '../types/overtime';

// Employee self-service: the logged-in employee's own overtime requests
export const overtimeRequestService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<OvertimeRequest>>>('/overtime-requests', { params })).data,

  create: async (payload: OvertimePayload) =>
    (await api.post<ApiResponse<OvertimeRequest>>('/overtime-requests', payload)).data,

  // Only your own pending request. Once HR approved it, HR voids it.
  cancel: async (id: number, reason?: string) =>
    (await api.put<ApiResponse<null>>(`/overtime-requests/${id}/cancel`, { reason: reason || undefined })).data,
};