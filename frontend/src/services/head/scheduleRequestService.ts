import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  CreateScheduleRequestPayload,
  EntryChange,
  HeadScheduleRequest,
  ScheduleRequestDetail,
  ScheduleRequestOptions,
} from '../../types/head/schedule';

// prefix: "head" -> /head/schedule-requests, "admin" -> /admin/schedule-requests,
// "payroll" -> /payroll/schedule-requests
// (an admin or payroll user who heads a department / unit section files requests the same way a Head does)
export function createScheduleRequestService(prefix: 'head' | 'admin' | 'payroll') {
  const url = `/${prefix}/schedule-requests`;

  return {
    options: async () => (await api.get<ApiResponse<ScheduleRequestOptions>>(`${url}/options`)).data,

    list: async (params: { status?: string; page?: number } = {}) =>
      (await api.get<ApiResponse<PaginatedResponse<HeadScheduleRequest>>>(url, { params })).data,

    get: async (id: number) => (await api.get<ApiResponse<ScheduleRequestDetail>>(`${url}/${id}`)).data,

    create: async (payload: CreateScheduleRequestPayload) =>
      (await api.post<ApiResponse<HeadScheduleRequest>>(url, payload)).data,

    updatePeriod: async (id: number, payload: { period_start: string; period_end: string }) =>
      (await api.put<ApiResponse<ScheduleRequestDetail>>(`${url}/${id}`, payload)).data,

    saveEntries: async (id: number, entries: EntryChange[]) =>
      (await api.put<ApiResponse<ScheduleRequestDetail>>(`${url}/${id}/entries`, { entries })).data,

    submit: async (id: number) => (await api.put<ApiResponse<ScheduleRequestDetail>>(`${url}/${id}/submit`)).data,

    discard: async (id: number) => (await api.delete<ApiResponse<null>>(`${url}/${id}`)).data,
  };
}

export type ScheduleRequestService = ReturnType<typeof createScheduleRequestService>;

export const scheduleRequestService = createScheduleRequestService('head');