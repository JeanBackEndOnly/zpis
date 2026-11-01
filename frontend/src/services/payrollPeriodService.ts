import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  GeneratePayload,
  PayrollPeriod,
  PeriodDetail,
  PeriodListData,
  PeriodListParams,
  PeriodPayload,
} from '../types/payrollPeriod';

// Payroll Periods (payroll step P2). Payroll only: /payroll/payroll-periods
const url = '/payroll/payroll-periods';

export const payrollPeriodService = {
  list: async (params: PeriodListParams = {}) =>
    (await api.get<ApiResponse<PeriodListData>>(url, { params })).data,

  show: async (id: number) => (await api.get<ApiResponse<PeriodDetail>>(`${url}/${id}`)).data,

  create: async (payload: PeriodPayload) =>
    (await api.post<ApiResponse<PayrollPeriod>>(url, payload)).data,

  generate: async (payload: GeneratePayload) =>
    (await api.post<ApiResponse<{ created: number; skipped: number }>>(`${url}/generate`, payload)).data,

  update: async (id: number, payload: PeriodPayload) =>
    (await api.put<ApiResponse<PayrollPeriod>>(`${url}/${id}`, payload)).data,

  open: async (id: number) => (await api.post<ApiResponse<PayrollPeriod>>(`${url}/${id}/open`)).data,

  close: async (id: number) => (await api.post<ApiResponse<PayrollPeriod>>(`${url}/${id}/close`)).data,
};