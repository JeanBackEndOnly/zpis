import api from '../../lib/axios';
import type { LeaveListResponse, LeaveRequest } from '../../types/leave';
import type { ApiResponse } from '../../types/api';

// Admin: view every leave request (read only). Approve / disapprove / void belong to HR.
// Admin files and cancels their OWN leave through leaveRequestService, like any employee.
export const leaveDetailService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<LeaveListResponse>('/admin/leave-details', { params })).data,

  get: async (id: number) => (await api.get<ApiResponse<LeaveRequest>>(`/admin/leave-details/${id}`)).data,

  approve: async (id: number) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/admin/leave-details/${id}/approve`)).data,

  disapprove: async (id: number, remark: string) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/admin/leave-details/${id}/disapprove`, { remark })).data,

  // Cancel / void instead of delete (remark required, credits are returned)
  void: async (id: number, remark: string) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/admin/leave-details/${id}/void`, { remark })).data,
};