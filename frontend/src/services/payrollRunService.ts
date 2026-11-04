import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type { Readiness } from '../types/attendanceSummary';
import type {
  HoldResult,
  RunBreakdown,
  RunOverview,
  RunParams,
  RunPeriodInfo,
  RunProgress,
} from '../types/payrollRun';

// Payroll Run workspace (payroll step P6). Payroll only: /payroll/...
const period = (id: number) => `/payroll/payroll-periods/${id}`;

export const payrollRunService = {
  overview: async (periodId: number, params: RunParams = {}) =>
    (await api.get<ApiResponse<RunOverview>>(`${period(periodId)}/run`, { params })).data,

  readiness: async (periodId: number) =>
    (await api.get<ApiResponse<Readiness>>(`${period(periodId)}/run/readiness`)).data,

  progress: async (periodId: number) =>
    (await api.get<ApiResponse<RunProgress | null>>(`${period(periodId)}/run/progress`)).data,

  // Starts a background job; the progress endpoint tells when it is done
  compute: async (periodId: number, employeeIds?: number[]) =>
    (await api.post<ApiResponse<RunProgress>>(`${period(periodId)}/compute`, { employee_ids: employeeIds })).data,

  submit: async (periodId: number, note?: string) =>
    (await api.put<ApiResponse<RunPeriodInfo>>(`${period(periodId)}/submit`, { note: note || undefined })).data,

  hold: async (detailId: number, held: boolean, holdReason?: string) =>
    (
      await api.put<ApiResponse<HoldResult>>(`/payroll/details/${detailId}/hold`, {
        held,
        hold_reason: held ? holdReason : undefined,
      })
    ).data,

  breakdown: async (detailId: number) =>
    (await api.get<ApiResponse<RunBreakdown>>(`/payroll/details/${detailId}`)).data,
};