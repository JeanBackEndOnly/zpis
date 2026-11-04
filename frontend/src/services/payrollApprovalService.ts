import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  ApprovalDetail,
  ApprovalScope,
  ApprovalSummary,
  RunBreakdown,
  RunParams,
} from '../types/payrollRun';

// Payroll Approvals (payroll step A4). Admin only: /admin/payroll-approvals
const url = '/admin/payroll-approvals';

export const payrollApprovalService = {
  list: async (scope: ApprovalScope = 'waiting') =>
    (await api.get<ApiResponse<ApprovalSummary[]>>(url, { params: { scope } })).data,

  show: async (periodId: number, params: RunParams = {}) =>
    (await api.get<ApiResponse<ApprovalDetail>>(`${url}/${periodId}`, { params })).data,

  breakdown: async (detailId: number) =>
    (await api.get<ApiResponse<RunBreakdown>>(`/admin/payroll-results/${detailId}`)).data,

  approve: async (periodId: number, remark?: string) =>
    (await api.post<ApiResponse<ApprovalSummary>>(`${url}/${periodId}/approve`, { approval_remark: remark || undefined }))
      .data,

  reject: async (periodId: number, remark: string) =>
    (await api.post<ApiResponse<ApprovalSummary>>(`${url}/${periodId}/reject`, { rejection_remark: remark })).data,

  release: async (periodId: number) =>
    (await api.post<ApiResponse<ApprovalSummary & { payslips: number; ledger_lines: number }>>(`${url}/${periodId}/release`))
      .data,

  reopen: async (periodId: number, reason: string) =>
    (await api.post<ApiResponse<ApprovalSummary>>(`${url}/${periodId}/reopen`, { reopen_reason: reason })).data,
};