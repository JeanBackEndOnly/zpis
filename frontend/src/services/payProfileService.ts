import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  PayProfileDetail,
  PayProfileListData,
  PayProfileListParams,
  PayProfilePayload,
} from '../types/payProfile';

// Pay Profiles and Rates (payroll step P1). Payroll only: /payroll/pay-profiles
const url = '/payroll/pay-profiles';

export const payProfileService = {
  list: async (params: PayProfileListParams = {}) =>
    (await api.get<ApiResponse<PayProfileListData>>(url, { params })).data,

  show: async (employeeId: number) =>
    (await api.get<ApiResponse<PayProfileDetail>>(`${url}/${employeeId}`)).data,

  update: async (employeeId: number, payload: PayProfilePayload) =>
    (await api.put<ApiResponse<PayProfileDetail>>(`${url}/${employeeId}`, payload)).data,
};