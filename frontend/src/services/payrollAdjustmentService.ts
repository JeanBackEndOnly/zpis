import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  Adjustment,
  AdjustmentListData,
  AdjustmentListParams,
  AdjustmentPayload,
} from '../types/payrollAdjustment';

// Adjustments (payroll step P4). Payroll only: /payroll/adjustments
const url = '/payroll/adjustments';

export const payrollAdjustmentService = {
  list: async (params: AdjustmentListParams = {}) =>
    (await api.get<ApiResponse<AdjustmentListData>>(url, { params })).data,

  create: async (payload: AdjustmentPayload) => (await api.post<ApiResponse<Adjustment>>(url, payload)).data,

  update: async (id: number, payload: { amount?: string; reason: string }) =>
    (await api.put<ApiResponse<Adjustment>>(`${url}/${id}`, payload)).data,

  cancel: async (id: number, reason: string) =>
    (await api.post<ApiResponse<Adjustment>>(`${url}/${id}/cancel`, { reason })).data,

  reverse: async (id: number, payload: { payroll_period_id: number; reason: string }) =>
    (await api.post<ApiResponse<Adjustment>>(`${url}/${id}/reverse`, payload)).data,
};