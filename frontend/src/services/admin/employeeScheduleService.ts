import { isAxiosError } from 'axios';
import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';
import type {
  EmployeeOptionsResponse,
  EmployeeSchedule,
  EmployeeSchedulePayload,
  Roster,
} from '../../types/admin/schedule';
import { createCrudService } from './crudService';

type Params = Record<string, string | number | undefined>;

// prefix: "admin" -> /admin/employee-schedules, "hr" -> /hr/employee-schedules
export function createEmployeeScheduleService(prefix: 'admin' | 'hr') {
  const base = `/${prefix}/employee-schedules`;
  const crud = createCrudService<EmployeeSchedule, EmployeeSchedulePayload>('employee-schedules', prefix);

  return {
    ...crud,

    // Assignable employees (ids are employee_information ids) + users missing Employment Details
    employeeOptions: async () => (await api.get<EmployeeOptionsResponse>(`${base}/employees`)).data,

    // The schedule board: one row per employee, one column per day
    roster: async (params: Params) => (await api.get<ApiResponse<Roster>>(`${base}/roster`, { params })).data,

    // CSV of the same board (same filters as the roster, but every page)
    exportCsv: async (params: Params) => {
      try {
        const res = await api.get<Blob>(`${base}/export`, {
          params,
          responseType: 'blob',
        });
        return res.data;
      } catch (err) {
        // With responseType "blob" the error body is a Blob too, so turn it back into JSON
        // to let getErrorMessage() read the server's message
        if (isAxiosError(err) && err.response?.data instanceof Blob) {
          try {
            err.response.data = JSON.parse(await err.response.data.text());
          } catch {
            // keep the blob if it is not JSON
          }
        }
        throw err;
      }
    },
  };
}

export type EmployeeScheduleService = ReturnType<typeof createEmployeeScheduleService>;

export const employeeScheduleService = createEmployeeScheduleService('admin');