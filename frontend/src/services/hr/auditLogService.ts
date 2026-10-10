import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { AuditLogFilterOptions, AuditLogParams, AuditLogRow } from '../../types/admin/auditLog';

// Shape returned by GET /hr/audit-logs
export interface HrAuditLogResponse extends ApiResponse<PaginatedResponse<AuditLogRow>> {
  filters: AuditLogFilterOptions;
}

export const hrAuditLogService = {
  list: async (params: AuditLogParams = {}) =>
    (await api.get<HrAuditLogResponse>('/hr/audit-logs', { params })).data,
};