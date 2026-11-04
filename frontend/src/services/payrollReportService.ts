import api from '../lib/axios';
import { payrollApiBase } from '../lib/payrollApiBase';
import type { ApiResponse } from '../types/api';
import type {
  ReportData,
  ReportFormat,
  ReportKey,
  ReportOptions,
  ReportParams,
} from '../types/payrollReport';

// Payroll Reports (payroll step P10, read only for Admin in step A7).
// Payroll: /payroll/reports   Admin: /admin/reports
const url = () => `${payrollApiBase()}/reports`;

const mimeTypes: Record<ReportFormat, string> = {
  pdf: 'application/pdf',
  xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  csv: 'text/csv',
};

export const payrollReportService = {
  options: async () => (await api.get<ApiResponse<ReportOptions>>(`${url()}/options`)).data,

  show: async (report: ReportKey, params: ReportParams = {}) =>
    (await api.get<ApiResponse<ReportData>>(`${url()}/${report}`, { params })).data,

  // The file is behind a login, so it is fetched with the token and saved by the browser
  export: async (report: ReportKey, format: ReportFormat, params: ReportParams = {}) =>
    (
      await api.get<Blob>(`${url()}/${report}/export`, {
        params: { ...params, format },
        responseType: 'blob',
        headers: { Accept: mimeTypes[format] },
      })
    ).data,
};