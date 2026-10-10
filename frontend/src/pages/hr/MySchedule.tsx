import MySchedulePage from '../../components/schedule/MySchedulePage';
import { myScheduleService } from '../../services/hr/myScheduleService';

// HR's own official schedule
export default function MySchedule() {
  return <MySchedulePage service={myScheduleService} />;
}