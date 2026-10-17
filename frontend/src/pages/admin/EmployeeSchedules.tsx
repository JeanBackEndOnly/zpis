// import { Link } from 'react-router-dom';
import EmployeeSchedulesPage from '../../components/schedule/EmployeeSchedulesPage';
import { employeeScheduleService } from '../../services/admin/employeeScheduleService';
import { scheduleTemplateService } from '../../services/admin/scheduleTemplateService';

// Admin: view every schedule. An admin does not assign schedules directly. If the admin heads a
// department / unit section, the schedule is filed as a request for HR to approve.
export default function EmployeeSchedules() {
  return (
    <EmployeeSchedulesPage
      service={employeeScheduleService}
      templateService={scheduleTemplateService}
      readOnly
      readOnlyNotice={
        <>
          You can view every schedule here. 
        </>
      }
    />
  );
}