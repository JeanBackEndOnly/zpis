import ScheduleRequestsPage from '../../components/schedule/ScheduleRequestsPage';
import { hrScheduleBatchService } from '../../services/hr/scheduleBatchService';

// HR: reviews the schedule requests submitted by heads (approve, or reject with a remark)
export default function ScheduleRequests() {
  return <ScheduleRequestsPage service={hrScheduleBatchService} variant="hr" />;
}