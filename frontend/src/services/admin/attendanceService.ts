import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AttendanceEmployeeOption,
  AttendanceLog,
  AttendanceSummary,
  Dtr,
  OvertimeSummary,
} from '../../types/attendance';

interface AttendanceListResponse extends ApiResponse<PaginatedResponse<AttendanceLog>> {
  summary: AttendanceSummary;
}

// Admin: attendance logs, the DTR by date range and the overtime summary. View only (HR edits attendance).
export const adminAttendanceService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<AttendanceListResponse>('/admin/attendance', { params })).data,

  dtr: async (params: { employee_id: number; date_from: string; date_to: string }) =>
    (await api.get<ApiResponse<Dtr>>('/admin/attendance/dtr', { params })).data,

  overtimeSummary: async (params: {
    date_from: string;
    date_to: string;
    department_id?: string | number;
    search?: string;
  }) => (await api.get<ApiResponse<OvertimeSummary>>('/admin/attendance/overtime-summary', { params })).data,

  employees: async (search?: string) =>
    (await api.get<ApiResponse<AttendanceEmployeeOption[]>>('/admin/attendance/employees', {
      params: { search: search || undefined },
    })).data,
};