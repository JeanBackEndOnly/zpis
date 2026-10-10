import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { LeaveEndorsementListResponse, LeaveRequest } from '../../types/leave';

// Head: leave requests of the department / unit this Head heads (never their own).
// A Head files and cancels their OWN leave through leaveRequestService, like any employee.
export const headLeaveEndorsementService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<LeaveEndorsementListResponse>('/head/leave-endorsements', { params })).data,

  get: async (id: number) => (await api.get<ApiResponse<LeaveRequest>>(`/head/leave-endorsements/${id}`)).data,

  // Pending requests only, once. The remark is optional. HR still approves or disapproves.
  endorse: async (id: number, remark?: string) =>
    (await api.put<ApiResponse<LeaveRequest>>(`/head/leave-endorsements/${id}/endorse`, { remark: remark || undefined }))
      .data,
};