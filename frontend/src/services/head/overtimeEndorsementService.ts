import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { OvertimeEndorsementListResponse, OvertimeRequest } from '../../types/overtime';

// Head: overtime requests of the department / unit this Head heads (never their own).
// A Head files and cancels their OWN overtime through overtimeRequestService, like any employee.
export const headOvertimeEndorsementService = {
  list: async (params: Record<string, string | number | undefined> = {}) =>
    (await api.get<OvertimeEndorsementListResponse>('/head/overtime-endorsements', { params })).data,

  get: async (id: number) => (await api.get<ApiResponse<OvertimeRequest>>(`/head/overtime-endorsements/${id}`)).data,

  // Pending requests only, once. The remark is optional. HR still approves or disapproves.
  endorse: async (id: number, remark?: string) =>
    (
      await api.put<ApiResponse<OvertimeRequest>>(`/head/overtime-endorsements/${id}/endorse`, {
        remark: remark || undefined,
      })
    ).data,
};