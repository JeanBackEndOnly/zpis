import MySchedulePage from '../../components/schedule/MySchedulePage';
import { myScheduleService } from '../../services/head/myScheduleService';

// The Head's own official schedule (view only)
export default function MySchedule() {
  return <MySchedulePage service={myScheduleService} />;
}