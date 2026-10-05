import api from '../../lib/axios';
import type { AuditLogEntry, EmployeeProfile, LeavePayload } from '../../types/admin/employeeProfile';
import type { ApiResponse, PaginatedResponse } from '../../types/api';

type ProfileResponse = ApiResponse<EmployeeProfile>;

export const employeeProfileService = {
  get: async (id: number) => (await api.get<ProfileResponse>(`/admin/employees/${id}`)).data,

  updatePersonal: async (id: number, payload: Record<string, string>) =>
    (await api.put<ProfileResponse>(`/admin/employees/${id}/personal`, payload)).data,

  updateEmployment: async (id: number, payload: Record<string, string | number | null>) =>
    (await api.put<ProfileResponse>(`/admin/employees/${id}/employment`, payload)).data,

  auditLogs: async (id: number, page = 1) =>
    (await api.get<ApiResponse<PaginatedResponse<AuditLogEntry>>>(`/admin/employees/${id}/audit-logs`, {
      params: { page, per_page: 10 },
    })).data,

  updateLeave: async (id: number, payload: LeavePayload) =>
    (await api.put<ProfileResponse>(`/admin/employees/${id}/leave`, payload)).data,
};