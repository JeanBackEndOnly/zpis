import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  Deduction,
  DeductionDetail,
  DeductionListData,
  DeductionListParams,
  DeductionPayload,
} from '../types/deduction';

// Deductions and loans (payroll step P4). Payroll only: /payroll/deductions
const url = '/payroll/deductions';

export const deductionService = {
  list: async (params: DeductionListParams = {}) =>
    (await api.get<ApiResponse<DeductionListData>>(url, { params })).data,

  show: async (id: number) => (await api.get<ApiResponse<DeductionDetail>>(`${url}/${id}`)).data,

  create: async (payload: DeductionPayload) => (await api.post<ApiResponse<Deduction>>(url, payload)).data,

  update: async (id: number, payload: { monthly_amortization?: string; reference_no?: string | null }) =>
    (await api.put<ApiResponse<Deduction>>(`${url}/${id}`, payload)).data,

  pause: async (id: number) => (await api.post<ApiResponse<Deduction>>(`${url}/${id}/pause`)).data,

  resume: async (id: number) => (await api.post<ApiResponse<Deduction>>(`${url}/${id}/resume`)).data,

  cancel: async (id: number, reason: string) =>
    (await api.post<ApiResponse<Deduction>>(`${url}/${id}/cancel`, { reason })).data,
};