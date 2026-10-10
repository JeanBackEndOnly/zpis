import { createEmployeeScheduleService } from '../admin/employeeScheduleService';

// HR: employee schedules on /hr/employee-schedules (own department / unit only for changes)
export const hrEmployeeScheduleService = createEmployeeScheduleService('hr');