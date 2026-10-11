import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type { MySchedule } from '../../types/hr/schedule';

export const myScheduleService = {
  // The logged-in Head's own official (approved) schedule, one entry per day
  get: async (params: { date_from: string; date_to: string }) =>
    (await api.get<ApiResponse<MySchedule>>('/head/my-schedule', { params })).data,
};