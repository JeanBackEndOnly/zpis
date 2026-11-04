import api from '../lib/axios';
import { payrollApiBase } from '../lib/payrollApiBase';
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
  // Admin can only list (the employee search of the Payroll Reports screen): /admin/pay-profiles
  list: async (params: PayProfileListParams = {}) =>
    (await api.get<ApiResponse<PayProfileListData>>(`${payrollApiBase()}/pay-profiles`, { params })).data,

  show: async (employeeId: number) =>
    (await api.get<ApiResponse<PayProfileDetail>>(`${url}/${employeeId}`)).data,

  update: async (employeeId: number, payload: PayProfilePayload) =>
    (await api.put<ApiResponse<PayProfileDetail>>(`${url}/${employeeId}`, payload)).data,
};