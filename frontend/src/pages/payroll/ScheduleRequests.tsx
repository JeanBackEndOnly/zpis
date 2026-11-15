import { scheduleRequestService } from '../../services/payroll/scheduleRequestService';
import ScheduleRequests from '../head/ScheduleRequests';

// Payroll > Scheduling > My Schedule Requests.
// A Payroll user who heads a department / unit section does not assign schedules directly:
// the schedule goes to HR as a request, the same way a Head's does.
export default function PayrollScheduleRequests() {
  return <ScheduleRequests service={scheduleRequestService} audience="payroll" />;
}