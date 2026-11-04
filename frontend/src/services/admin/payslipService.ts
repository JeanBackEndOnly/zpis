import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AllPayslipDetail,
  AllPayslipOptions,
  AllPayslipParams,
  AllPayslipRow,
  AllPayslipsApi,
} from '../../types/payslip';

// All Payslips for Admin (payroll step A6). Released and draft payslips of every employee. /admin/payslips
// Read only: Admin cannot generate, reprint or reissue.
const url = '/admin/payslips';

export const adminPayslipService: AllPayslipsApi = {
  options: async () => (await api.get<ApiResponse<AllPayslipOptions>>(`${url}/options`)).data,

  list: async (params: AllPayslipParams = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<AllPayslipRow>>>(url, { params })).data,

  show: async (id: number) => (await api.get<ApiResponse<AllPayslipDetail>>(`${url}/${id}`)).data,

  // The PDF is behind a login, so it is fetched with the token and handled as a file in the browser
  pdf: async (id: number, download = false) =>
    (
      await api.get<Blob>(`${url}/${id}/file`, {
        params: download ? { download: 1 } : undefined,
        responseType: 'blob',
        headers: { Accept: 'application/pdf' },
      })
    ).data,
};