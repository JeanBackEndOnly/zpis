import { scheduleRequestService } from '../../services/admin/scheduleRequestService';
import ScheduleRequests from '../head/ScheduleRequests';

// Admin > Scheduling > My Schedule Requests.
// An admin who heads a department / unit section does not assign schedules directly:
// the schedule goes to HR as a request, the same way a Head's does.
export default function AdminScheduleRequests() {
  return <ScheduleRequests service={scheduleRequestService} audience="admin" />;
}