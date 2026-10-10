import ScheduleRequestsPage from '../../components/schedule/ScheduleRequestsPage';
import { scheduleBatchService } from '../../services/admin/scheduleBatchService';

// Admin: sees every schedule request and approves HR's own schedule (override)
export default function ScheduleApprovals() {
  return <ScheduleRequestsPage service={scheduleBatchService} variant="admin" />;
}