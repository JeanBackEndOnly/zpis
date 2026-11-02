import api from '../../lib/axios';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type {
  AllPayslipDetail,
  AllPayslipOptions,
  AllPayslipParams,
  AllPayslipRow,
} from '../../types/payslip';

// All Payslips for HR (payroll step H2). Released payslips of every employee. /hr/payslips
const url = '/hr/payslips';

export const hrPayslipService = {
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