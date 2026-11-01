import api from '../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../types/api';
import type {
  AttendanceSummariesTotals,
  PayrollAttendanceSummaryItem,
  ReadinessReport,
} from '../types/payrollAttendance';

interface AttendanceSummariesIndexResponse {
  period: {
    id: number;
    period_start: string;
    period_end: string;
    pay_date: string;
    period_type: string;
    status: string;
    is_locked: boolean;
  } | null;
  summaries: PaginatedResponse<PayrollAttendanceSummaryItem>;
  totals: AttendanceSummariesTotals | null;
}

export const payrollAttendanceService = {
  list: async (params: {
    payroll_period_id?: number;
    department_id?: number;
    unit_section_id?: number;
    search?: string;
    page?: number;
    per_page?: number;
  }) => {
    return (
      await api.get<ApiResponse<AttendanceSummariesIndexResponse>>('/payroll/attendance-summaries', {
        params,
      })
    ).data;
  },

  show: async (employeeId: number, payrollPeriodId: number) => {
    return (
      await api.get<
        ApiResponse<{
          period: { id: number; period_start: string; period_end: string; status: string };
          employee: Record<string, unknown>;
          summary: PayrollAttendanceSummaryItem | null;
        }>
      >(`/payroll/attendance-summaries/${employeeId}`, {
        params: { payroll_period_id: payrollPeriodId },
      })
    ).data;
  },

  process: async (payrollPeriodId: number, employeeId?: number) => {
    return (
      await api.post<ApiResponse<{ payroll_period_id: number; processed_count: number }>>(
        '/payroll/attendance-summaries/process',
        {
          payroll_period_id: payrollPeriodId,
          employee_id: employeeId || undefined,
        }
      )
    ).data;
  },

  readiness: async (payrollPeriodId: number) => {
    return (
      await api.get<ApiResponse<ReadinessReport>>('/payroll/attendance-summaries/readiness', {
        params: { payroll_period_id: payrollPeriodId },
      })
    ).data;
  },

  lockCheck: async (date: string) => {
    return (
      await api.get<
        ApiResponse<{
          date: string;
          is_locked: boolean;
          locking_period: {
            id: number;
            period_start: string;
            period_end: string;
            status: string;
          } | null;
        }>
      >('/payroll/attendance-summaries/lock-check', {
        params: { date },
      })
    ).data;
  },
};