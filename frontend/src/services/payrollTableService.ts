import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  PayrollTableCoverage,
  PayrollTableData,
  PayrollTableListParams,
  PayrollTableName,
  PayrollTablePayload,
  PayrollTableRow,
} from '../types/payrollTable';

// Admin changes the tables (/admin/payroll-tables). Payroll only looks at them (/payroll/payroll-tables).
export type PayrollTablePrefix = 'admin' | 'payroll';

export function createPayrollTableService(prefix: PayrollTablePrefix) {
  const url = `/${prefix}/payroll-tables`;

  return {
    list: async (table: PayrollTableName, params: PayrollTableListParams = {}) =>
      (await api.get<ApiResponse<PayrollTableData>>(`${url}/${table}`, { params })).data,

    coverage: async () => (await api.get<ApiResponse<PayrollTableCoverage>>(`${url}/coverage`)).data,

    create: async (table: PayrollTableName, payload: PayrollTablePayload) =>
      (await api.post<ApiResponse<PayrollTableRow>>(`${url}/${table}`, payload)).data,

    update: async (table: PayrollTableName, id: number, payload: PayrollTablePayload) =>
      (await api.put<ApiResponse<PayrollTableRow>>(`${url}/${table}/${id}`, payload)).data,

    retire: async (table: PayrollTableName, id: number, effectiveTo: string) =>
      (await api.post<ApiResponse<PayrollTableRow>>(`${url}/${table}/${id}/retire`, { effective_to: effectiveTo })).data,

    remove: async (table: PayrollTableName, id: number) =>
      (await api.delete<ApiResponse<null>>(`${url}/${table}/${id}`)).data,
  };
}

export type PayrollTableService = ReturnType<typeof createPayrollTableService>;