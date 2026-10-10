import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { HrDashboardSummary } from '../../types/hr/dashboard';

export const hrDashboardService = {
  summary: async () => (await api.get<ApiResponse<HrDashboardSummary>>('/hr/dashboard')).data,
};