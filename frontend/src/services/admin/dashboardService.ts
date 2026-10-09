import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { DashboardSummary } from '../../types/admin/dashboard';

export const dashboardService = {
  summary: async () => (await api.get<ApiResponse<DashboardSummary>>('/admin/dashboard')).data,
};