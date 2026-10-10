import MySchedulePage from '../../components/schedule/MySchedulePage';
import { myScheduleService } from '../../services/admin/myScheduleService';

// Admin's own official schedule
export default function MySchedule() {
  return <MySchedulePage service={myScheduleService} />;
}