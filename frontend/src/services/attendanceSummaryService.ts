import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type { AttendanceSummaryData, Readiness } from '../types/attendanceSummary';

// Attendance, leave and overtime processing (payroll step P3), one payroll period at a time.
const url = (periodId: number) => `/payroll/payroll-periods/${periodId}/attendance`;

export const attendanceSummaryService = {
  list: async (periodId: number) =>
    (await api.get<ApiResponse<AttendanceSummaryData>>(url(periodId))).data,

  readiness: async (periodId: number) =>
    (await api.get<ApiResponse<Readiness>>(`${url(periodId)}/readiness`)).data,

  process: async (periodId: number) =>
    (await api.post<ApiResponse<{ processed: number }>>(`${url(periodId)}/process`)).data,
};