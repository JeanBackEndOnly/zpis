import api from '../../lib/axios';
import type { LeaveListResponse, LeaveRequest } from '../../types/leave';
import type { ApiResponse } from '../../types/api';

// HR: view every leave request and review it (never your own: the server refuses that).
// HR files and cancels their OWN leave through leaveRequestService, like any employee.
export const hrLeaveDetailService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<LeaveListResponse>('/hr/leave-details', { params })).data,

  get: async (id: number) => (await api.get<ApiResponse<LeaveRequest>>(`/hr/leave-details/${id}`)).data,

  // Pending only. Vacation, sick and special leave are deducted from the leave credits.
  approve: async (id: number) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/hr/leave-details/${id}/approve`)).data,

  // Pending only. Remark required.
  disapprove: async (id: number, remark: string) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/hr/leave-details/${id}/disapprove`, { remark })).data,

  // Cancel / void instead of delete (remark required, credits are returned).
  // Also used to confirm an employee's cancellation request.
  void: async (id: number, remark: string) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/hr/leave-details/${id}/void`, { remark })).data,
};