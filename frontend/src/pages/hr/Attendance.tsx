import AttendancePage from '../../components/attendance/AttendancePage';
import { hrAttendanceService } from '../../services/hr/attendanceService';

// HR: view attendance logs and the DTR, and edit a log for personal reasons or biometric bugs (remark required, logged)
export default function Attendance() {
  return (
    <AttendancePage
      service={hrAttendanceService}
      description="View attendance logs and each employee's Daily Time Record by date range. Edit a log only for personal reasons or biometric errors; a remark is required and every edit is logged."
    />
  );
}