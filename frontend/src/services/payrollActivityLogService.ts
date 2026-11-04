import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type { ActivityLogData, ActivityLogFilterOptions, ActivityLogParams } from '../types/payrollActivityLog';

// Shape returned by GET /payroll/activity-log
export interface ActivityLogResponse extends ApiResponse<ActivityLogData> {
  filters: ActivityLogFilterOptions;
}

// Payroll Activity Log (payroll step P12). Payroll only: /payroll/activity-log
export const payrollActivityLogService = {
  list: async (params: ActivityLogParams = {}) =>
    (await api.get<ActivityLogResponse>('/payroll/activity-log', { params })).data,
};