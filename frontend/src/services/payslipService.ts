import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type { PayslipDetail, PayslipListData, PayslipListParams } from '../types/payslip';

// My Payslip (payroll step E1). Every role: only your own released payslips. /my-payslips
const url = '/my-payslips';

export const payslipService = {
  list: async (params: PayslipListParams = {}) =>
    (await api.get<ApiResponse<PayslipListData>>(url, { params })).data,

  show: async (id: number) => (await api.get<ApiResponse<PayslipDetail>>(`${url}/${id}`)).data,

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