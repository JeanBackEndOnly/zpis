import api from '../../lib/axios';
import type { AuditLogEntry, EmployeeProfile, LeavePayload } from '../../types/admin/employeeProfile';
import type { ApiResponse, PaginatedResponse } from '../../types/api';

type ProfileResponse = ApiResponse<EmployeeProfile>;

// The HR panel (/hr/...) uses the HR endpoints, the admin panel uses the admin ones
const url = (id: number, path = '') =>
  `${window.location.pathname.startsWith('/hr') ? '/hr' : '/admin'}/employees/${id}${path}`;

export const employeeProfileService = {
  get: async (id: number) => (await api.get<ProfileResponse>(url(id))).data,

  updatePersonal: async (id: number, payload: Record<string, string>) =>
    (await api.put<ProfileResponse>(url(id, '/personal'), payload)).data,

  updateEmployment: async (id: number, payload: Record<string, string | number | null>) =>
    (await api.put<ProfileResponse>(url(id, '/employment'), payload)).data,

  auditLogs: async (id: number, page = 1) =>
    (await api.get<ApiResponse<PaginatedResponse<AuditLogEntry>>>(url(id, '/audit-logs'), {
      params: { page, per_page: 10 },
    })).data,

  updateLeave: async (id: number, payload: LeavePayload) =>
    (await api.put<ProfileResponse>(url(id, '/leave'), payload)).data,

  // Archives the employee record (soft delete): history and audit log are kept
  archive: async (id: number) => (await api.put<ApiResponse<null>>(url(id, '/archive'))).data,
};