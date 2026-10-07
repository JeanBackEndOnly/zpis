import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AttendanceEmployeeOption,
  AttendanceLog,
  AttendanceSummary,
  Dtr,
} from '../../types/attendance';

interface AttendanceListResponse extends ApiResponse<PaginatedResponse<AttendanceLog>> {
  summary: AttendanceSummary;
}

// Admin: attendance logs and the DTR by date range. View only (HR edits attendance).
export const adminAttendanceService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<AttendanceListResponse>('/admin/attendance', { params })).data,

  dtr: async (params: { employee_id: number; date_from: string; date_to: string }) =>
    (await api.get<ApiResponse<Dtr>>('/admin/attendance/dtr', { params })).data,

  employees: async (search?: string) =>
    (await api.get<ApiResponse<AttendanceEmployeeOption[]>>('/admin/attendance/employees', {
      params: { search: search || undefined },
    })).data,
};