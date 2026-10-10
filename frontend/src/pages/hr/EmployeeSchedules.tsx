import EmployeeSchedulesPage from '../../components/schedule/EmployeeSchedulesPage';
import { hrEmployeeScheduleService } from '../../services/hr/employeeScheduleService';
import { hrScheduleTemplateService } from '../../services/hr/scheduleTemplateService';

// HR: view every schedule, assign only inside a department / unit HR is assigned to head
export default function EmployeeSchedules() {
  return <EmployeeSchedulesPage service={hrEmployeeScheduleService} templateService={hrScheduleTemplateService} />;
}