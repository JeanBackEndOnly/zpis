import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AttendanceEmployeeOption,
  AttendanceLog,
  AttendanceStatus,
  AttendanceSummary,
  Dtr,
  OvertimeSummary,
} from '../../types/attendance';

interface AttendanceListResponse extends ApiResponse<PaginatedResponse<AttendanceLog>> {
  summary: AttendanceSummary;
}

// What HR sends when editing a log (a remark is always required)
export interface AttendanceUpdatePayload {
  time_in: string; // "HH:mm" (time in)
  time_out_am: string | null; // "HH:mm" or null (time out for break)
  time_in_pm: string | null; // "HH:mm" or null (time in after break)
  time_out: string | null; // "HH:mm" or null (time out, end of the day)
  attendance_status: AttendanceStatus;
  late_minutes: number;
  undertime_minutes: number;
  edit_remark: string;
}

// HR: attendance logs, the DTR by date range, the overtime summary, and edits (remark required, logged)
export const hrAttendanceService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<AttendanceListResponse>('/hr/attendance', { params })).data,

  dtr: async (params: { employee_id: number; date_from: string; date_to: string }) =>
    (await api.get<ApiResponse<Dtr>>('/hr/attendance/dtr', { params })).data,

  overtimeSummary: async (params: {
    date_from: string;
    date_to: string;
    department_id?: string | number;
    search?: string;
  }) => (await api.get<ApiResponse<OvertimeSummary>>('/hr/attendance/overtime-summary', { params })).data,

  employees: async (search?: string) =>
    (await api.get<ApiResponse<AttendanceEmployeeOption[]>>('/hr/attendance/employees', {
      params: { search: search || undefined },
    })).data,

  update: async (id: number, payload: AttendanceUpdatePayload) =>
    (await api.put<ApiResponse<AttendanceLog>>(`/hr/attendance/${id}`, payload)).data,
};