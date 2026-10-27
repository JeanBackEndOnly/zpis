import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  Holiday,
  HolidayCopyPayload,
  HolidayListData,
  HolidayListParams,
  HolidayPayload,
} from '../types/holiday';

// The calendar is shared: Admin uses /admin/holidays and Payroll uses /payroll/holidays
export type HolidayPrefix = 'admin' | 'payroll';

export function createHolidayService(prefix: HolidayPrefix) {
  const url = `/${prefix}/holidays`;

  return {
    list: async (params: HolidayListParams = {}) =>
      (await api.get<ApiResponse<HolidayListData>>(url, { params })).data,

    create: async (payload: HolidayPayload) => (await api.post<ApiResponse<Holiday>>(url, payload)).data,

    update: async (id: number, payload: HolidayPayload) =>
      (await api.put<ApiResponse<Holiday>>(`${url}/${id}`, payload)).data,

    remove: async (id: number) => (await api.delete<ApiResponse<null>>(`${url}/${id}`)).data,

    copy: async (payload: HolidayCopyPayload) =>
      (await api.post<ApiResponse<{ created: number; skipped: number }>>(`${url}/copy`, payload)).data,
  };
}

export type HolidayService = ReturnType<typeof createHolidayService>;