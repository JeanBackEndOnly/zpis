import EmployeeSchedulesPage from '../../components/schedule/EmployeeSchedulesPage';
import { employeeScheduleService } from '../../services/admin/employeeScheduleService';
import { scheduleTemplateService } from '../../services/admin/scheduleTemplateService';

// Admin: view every schedule, assign only inside a department / unit the admin heads
export default function EmployeeSchedules() {
  return <EmployeeSchedulesPage service={employeeScheduleService} templateService={scheduleTemplateService} />;
}