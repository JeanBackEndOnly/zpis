import AttendancePage from '../../components/attendance/AttendancePage';
import { adminAttendanceService } from '../../services/admin/attendanceService';

// Admin: view attendance logs, each employee's Daily Time Record and the approved overtime summary (view only: attendance is edited by HR)
export default function Attendance() {
  return (
    <AttendancePage
      service={adminAttendanceService}
      description="View attendance logs, each employee's Daily Time Record by date range, and the approved overtime of all employees per period. Attendance is edited by HR."
    />
  );
}