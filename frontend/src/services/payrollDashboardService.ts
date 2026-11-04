import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type { PayrollDashboardData } from '../types/payrollDashboard';

// Payroll Dashboard (payroll step P11). Payroll only: /payroll/dashboard
export const payrollDashboardService = {
  show: async (periodId?: number) =>
    (await api.get<ApiResponse<PayrollDashboardData>>('/payroll/dashboard', { params: { period_id: periodId } }))
      .data,
};  