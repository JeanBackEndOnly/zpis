import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { AuditLogFilterOptions, AuditLogParams, AuditLogRow } from '../../types/admin/auditLog';

// Shape returned by GET /admin/audit-logs
export interface AuditLogResponse extends ApiResponse<PaginatedResponse<AuditLogRow>> {
  filters: AuditLogFilterOptions;
}

export const auditLogService = {
  list: async (params: AuditLogParams = {}) =>
    (await api.get<AuditLogResponse>('/admin/audit-logs', { params })).data,
};