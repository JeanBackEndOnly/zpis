import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AllPayslipDetail,
  AllPayslipOptions,
  AllPayslipParams,
  AllPayslipRow,
  AllPayslipsApi,
  GeneratePayslipsResult,
} from '../../types/payslip';

// All Payslips for Payroll (payroll step P9). Released and draft payslips of every employee. /payroll/payslips
// Payroll can also batch generate the drafts of a period and reprint a payslip (both logged by the backend).
const url = '/payroll/payslips';

export const payrollPayslipService: AllPayslipsApi = {
  options: async () => (await api.get<ApiResponse<AllPayslipOptions>>(`${url}/options`)).data,

  list: async (params: AllPayslipParams = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<AllPayslipRow>>>(url, { params })).data,

  show: async (id: number) => (await api.get<ApiResponse<AllPayslipDetail>>(`${url}/${id}`)).data,

  pdf: async (id: number, download = false) =>
    (
      await api.get<Blob>(`${url}/${id}/file`, {
        params: download ? { download: 1 } : undefined,
        responseType: 'blob',
        headers: { Accept: 'application/pdf' },
      })
    ).data,

  // Draft payslips for everyone in the period who is not on hold
  generate: async (periodId: number) =>
    (await api.post<ApiResponse<GeneratePayslipsResult>>(`/payroll/payroll-periods/${periodId}/payslips/generate`, {})).data,

  // The same file again, recorded as a reprint
  reprint: async (id: number) =>
    (
      await api.post<Blob>(`${url}/${id}/reprint`, null, {
        responseType: 'blob',
        headers: { Accept: 'application/pdf' },
      })
    ).data,
};