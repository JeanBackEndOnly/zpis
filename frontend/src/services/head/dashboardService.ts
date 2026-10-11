import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { HeadDashboardSummary } from '../../types/head/dashboard';

export const headDashboardService = {
  // GET /head/dashboard: the signed-in Head's Account Summary
  summary: async () => (await api.get<ApiResponse<HeadDashboardSummary>>('/head/dashboard')).data,
};