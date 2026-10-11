import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { EmployeeDashboardSummary } from '../../types/employee/dashboard';

export const employeeDashboardService = {
  // GET /employee/dashboard: the signed-in Employee's Account Summary
  summary: async () => (await api.get<ApiResponse<EmployeeDashboardSummary>>('/employee/dashboard')).data,
};