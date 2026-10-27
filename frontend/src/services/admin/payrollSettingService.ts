import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type {
  PayrollSettingHistoryRow,
  PayrollSettingPayload,
  PayrollSettingsData,
} from '../../types/admin/payrollSetting';

export const payrollSettingService = {
  list: async () => (await api.get<ApiResponse<PayrollSettingsData>>('/admin/payroll-settings')).data,

  history: async (key: string) =>
    (await api.get<ApiResponse<PayrollSettingHistoryRow[]>>(`/admin/payroll-settings/${key}/history`)).data,

  update: async (key: string, payload: PayrollSettingPayload) =>
    (await api.put<ApiResponse<null>>(`/admin/payroll-settings/${key}`, payload)).data,
};