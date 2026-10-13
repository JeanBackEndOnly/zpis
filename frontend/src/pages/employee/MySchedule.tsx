import MySchedulePage from '../../components/schedule/MySchedulePage';
import { myScheduleService } from '../../services/employee/myScheduleService';

// Employee portal > View Schedule > My Schedule
// Role-Permission Matrix (Employee): View Schedule - Own approved schedule (view only).
// Only Approved schedules are official, so drafts and rejected requests never show up here.
export default function MySchedule() {
  return <MySchedulePage service={myScheduleService} />;
}