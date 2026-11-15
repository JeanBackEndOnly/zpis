import { createScheduleRequestService } from '../head/scheduleRequestService';

// Payroll (who heads a department / unit section): schedule requests for HR to approve
export const scheduleRequestService = createScheduleRequestService('payroll');