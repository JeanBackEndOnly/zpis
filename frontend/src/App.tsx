import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import AdminLayout from './components/admin/AdminLayout';
import EmployeeLayout from './components/employee/EmployeeLayout';
import { employeePages } from './components/employee/employeeNav';
import HeadLayout from './components/head/HeadLayout';
import { headPages } from './components/head/headNav';
import HrLayout from './components/hr/HrLayout';
import { hrPages } from './components/hr/hrNav';
import PayrollLayout from './components/payroll/PayrollLayout';
import { payrollPages } from './components/payroll/payrollNav';
import { ToastProvider } from './components/Toast/ToastProvider';
import { AuthProvider } from './features/auth/AuthProvider';
import RequireAuth from './features/auth/RequireAuth';
import { useAuth } from './features/auth/useAuth';
import Home from './pages/Home';
import Login from './pages/Login';
import MyLeave from './pages/MyLeave';
import ComingSoon from './pages/admin/ComingSoon';
import Dashboard from './pages/admin/Dashboard';
import Departments from './pages/admin/Departments';
import EmployeeProfile from './pages/admin/EmployeeProfile';
import EmployeeSchedules from './pages/admin/EmployeeSchedules';
import Employees from './pages/admin/Employees';
import MySchedule from './pages/admin/MySchedule';
import LeaveManagement from './pages/admin/LeaveManagement';
import Positions from './pages/admin/Positions';
import ScheduleTemplates from './pages/admin/ScheduleTemplates';
import UnitSections from './pages/admin/UnitSections';
import EmployeeFiles from './pages/admin/EmployeeFiles';
import AttendanceKiosk from './pages/AttendanceKiosk';
import Attendance from './pages/admin/Attendance';
import BiometricVerify from './pages/admin/BiometricVerify';
import Personnel201Files from './pages/admin/Personnel201Files';
import MyPersonnelFile from './pages/admin/MyPersonnelFile';
import Announcements from './pages/admin/Announcements';
import OvertimeManagement from './pages/admin/OvertimeManagement';
import AccountSettings from './pages/admin/AccountSettings';
import MyOvertime from './pages/MyOvertime';
import AuditLogs from './pages/admin/AuditLogs';
import ScheduleApprovals from './pages/admin/ScheduleApprovals';
import AdminScheduleRequests from './pages/admin/ScheduleRequests';
import ArchivedAccounts from './pages/admin/ArchivedAccounts';
import HrAccountSettings from './pages/hr/AccountSettings';
import HrAccounts from './pages/hr/Accounts';
import HrAllPayslips from './pages/hr/AllPayslips';
import HrAnnouncements from './pages/hr/Announcements';
import HrAttendance from './pages/hr/Attendance';
import HrBiometricVerify from './pages/hr/BiometricVerify';
import HrDashboard from './pages/hr/Dashboard';
import HrDepartments from './pages/hr/Departments';
import HrEmployeeFiles from './pages/hr/EmployeeFiles';
import HrEmployeeProfile from './pages/hr/EmployeeProfile';
import HrEmployeeProfiles from './pages/hr/EmployeeProfiles';
import HrEmployeeSchedules from './pages/hr/EmployeeSchedules';
import HrLeaveRequests from './pages/hr/LeaveRequests';
import HrMyLeave from './pages/hr/MyLeave';
import HrMyOvertime from './pages/hr/MyOvertime';
import HrMyPersonnelFile from './pages/hr/MyPersonnelFile';
import HrMySchedule from './pages/hr/MySchedule';
import HrOvertimeRequests from './pages/hr/OvertimeRequests';
import HrPersonnel201Files from './pages/hr/Personnel201Files';
import HrPositions from './pages/hr/Positions';
import HrScheduleRequests from './pages/hr/ScheduleRequests';
import HrScheduleTemplates from './pages/hr/ScheduleTemplates';
import HrUnitSections from './pages/hr/UnitSections';
import HrUserLogs from './pages/hr/UserLogs';
import HeadAccountSettings from './pages/head/AccountSettings';
import HeadAnnouncements from './pages/head/Announcements';
import HeadDashboard from './pages/head/Dashboard';
import HeadLeaveEndorsements from './pages/head/LeaveEndorsements';
import HeadMyLeave from './pages/head/MyLeave';
import HeadMyOvertime from './pages/head/MyOvertime';
import HeadMyPersonnelFile from './pages/head/MyPersonnelFile';
import HeadMySchedule from './pages/head/MySchedule';
import HeadScheduleRequests from './pages/head/ScheduleRequests';
import HeadOvertimeEndorsements from './pages/head/OvertimeEndorsements';
import EmployeeAccountSettings from './pages/employee/AccountSettings';
import EmployeeDashboard from './pages/employee/Dashboard';
import EmployeeMyLeave from './pages/employee/MyLeave';
import EmployeeMyOvertime from './pages/employee/MyOvertime';
import EmployeeMyPersonnelFile from './pages/employee/MyPersonnelFile';
import EmployeeMySchedule from './pages/employee/MySchedule';
import PayrollHome from './pages/payroll/Dashboard';
import PayrollScheduleRequests from './pages/payroll/ScheduleRequests';
import PayrollSettings from './pages/admin/PayrollSettings';
import Holidays from './pages/admin/Holidays';
import PayrollHolidays from './pages/payroll/Holidays';
import PayProfiles from './pages/payroll/PayProfiles';
import PayProfileDetail from './pages/payroll/PayProfileDetail';
import PayrollTables from './pages/admin/PayrollTables';
import PayrollTablesView from './pages/payroll/PayrollTables';
import PayrollPeriods from './pages/payroll/PayrollPeriods';
import PayrollPeriodDetail from './pages/payroll/PayrollPeriodDetail';
import AttendanceSummaries from './pages/payroll/AttendanceSummaries';
import Adjustments from './pages/payroll/Adjustments';
import Deductions from './pages/payroll/Deductions';
import MyPayslip from './pages/payslip/MyPayslip';
import AdminAllPayslips from './pages/admin/AllPayslips';
import PayrollAllPayslips from './pages/payroll/AllPayslips';
import PayrollReports from './pages/payroll/PayrollReports';
import PayrollDashboard from './pages/payroll/PayrollDashboard';
import PayrollActivityLog from './pages/payroll/ActivityLog';
import PayrollRun from './pages/payroll/PayrollRun';
import PayrollApprovals from './pages/admin/PayrollApprovals';
import PayrollApprovalReview from './pages/admin/PayrollApprovalReview';

// HR pages that are built. Every other HR page in hrPages is still "coming soon".
const hrBuiltPaths = new Set([
  'accounts',
  'employees',
  'biometric-verify',
  'my-201-file',
  'personnel-201-files',
  'departments',
  'unit-sections',
  'positions',
  'leave-management',
  'my-leave',
  'overtime',
  'my-overtime',
  'schedule-templates',
  'schedule-requests',
  'employee-schedules',
  'my-schedule',
  'announcements',
  'user-logs',
  'account-settings',
  'attendance',
  'my-payslip',
  'all-payslips',
]);

// Head pages that are built. Every other Head page in headPages is still "coming soon".
const headBuiltPaths = new Set([
  'schedule-requests',
  'my-schedule',
  'my-leave',
  'leave-endorsements',
  'my-overtime',
  'overtime-endorsements',
  'my-201-file',
  'my-payslip',
  'announcements',
  'account-settings',
]);

// Employee pages that are built. Every other Employee page in employeePages is still "coming soon".
const employeeBuiltPaths = new Set(['my-leave', 'my-overtime', 'my-schedule', 'my-201-file', 'my-payslip', 'account-settings']);

// HR has its own panel at /hr, so HR users who land on /admin are sent there
function AdminHome() {
  const { user } = useAuth();
  return user?.user_role === 'hr' ? <Navigate to="/hr" replace /> : <Dashboard />;
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <ToastProvider>
          <Routes>
            <Route path="/login" element={<Login />} />
            <Route path="/attendance" element={<AttendanceKiosk />} />
            <Route path="/biometric-test" element={<Navigate to="/attendance" replace />} />
            <Route path="/fingerprint-test" element={<Navigate to="/attendance" replace />} />
            
            <Route element={<RequireAuth />}>
              <Route path="/" element={<Home />} />
              <Route path="/leave" element={<MyLeave />} />
              <Route path="/overtime" element={<MyOvertime />} />
            </Route>

            <Route element={<RequireAuth roles={['admin', 'hr']} />}>
              <Route path="/admin" element={<AdminLayout />}>
                <Route index element={<AdminHome />} />
                {/* Admin and HR */}
                <Route path="employees" element={<Employees />} />
                <Route path="biometric-verify" element={<BiometricVerify />} />
                <Route path="overtime" element={<OvertimeManagement />} />

                {/* Admin only (HR pages are added as each module is opened to HR) */}
                <Route element={<RequireAuth roles={['admin']} />}>
                  <Route path="employees/:id" element={<EmployeeProfile />} />
                  <Route path="my-201-file" element={<MyPersonnelFile />} />
                  <Route path="my-payslip" element={<MyPayslip />} />
                  <Route path="all-payslips" element={<AdminAllPayslips />} />
                  <Route path="personnel-201-files" element={<Personnel201Files />} />
                  <Route path="personnel-201-files/:id" element={<EmployeeFiles />} />
                  <Route path="departments" element={<Departments />} />
                  <Route path="unit-sections" element={<UnitSections />} />
                  <Route path="positions" element={<Positions />} />
                  <Route path="schedule-templates" element={<ScheduleTemplates />} />
                  <Route path="employee-schedules" element={<EmployeeSchedules />} />
                  <Route path="schedule-requests" element={<AdminScheduleRequests />} />
                  <Route path="schedule-approvals" element={<ScheduleApprovals />} />
                  <Route path="my-schedule" element={<MySchedule />} />
                  <Route path="audit-logs" element={<AuditLogs />} />
                  <Route path="archived-accounts" element={<ArchivedAccounts />} />
                  <Route path="leave-management" element={<LeaveManagement />} />
                  <Route path="attendance" element={<Attendance />} />
                  <Route path="announcements" element={<Announcements />} />
                  <Route path="account-settings" element={<AccountSettings />} />
                  <Route path="payroll-settings" element={<PayrollSettings />} />
                  <Route path="holidays" element={<Holidays />} />
                  <Route path="payroll-tables" element={<PayrollTables />} />
                  {/* A4: Payroll Approvals (runs waiting for approval, review, approve, reject, release, reopen) */}
                  <Route path="payroll-approvals" element={<PayrollApprovals />} />
                  <Route path="payroll-approvals/:periodId" element={<PayrollApprovalReview />} />
                  {/* A7: Payroll Reports, read only (the same screen as Payroll; the page calls /admin/reports) */}
                  <Route path="payroll-reports" element={<PayrollReports />} />
                </Route>
              </Route>
            </Route>

            {/* HR panel (pages not built yet show "coming soon") */}
            <Route element={<RequireAuth roles={['hr']} />}>
              <Route path="/hr" element={<HrLayout />}>
                <Route index element={<HrDashboard />} />

                <Route path="accounts" element={<HrAccounts />} />
                <Route path="employees" element={<HrEmployeeProfiles />} />
                <Route path="employees/:id" element={<HrEmployeeProfile />} />
                <Route path="biometric-verify" element={<HrBiometricVerify />} />
                <Route path="my-201-file" element={<HrMyPersonnelFile />} />
                <Route path="personnel-201-files" element={<HrPersonnel201Files />} />
                <Route path="personnel-201-files/:id" element={<HrEmployeeFiles />} />
                <Route path="departments" element={<HrDepartments />} />
                <Route path="unit-sections" element={<HrUnitSections />} />
                <Route path="positions" element={<HrPositions />} />
                <Route path="leave-management" element={<HrLeaveRequests />} />
                <Route path="my-leave" element={<HrMyLeave />} />
                <Route path="overtime" element={<HrOvertimeRequests />} />
                <Route path="my-overtime" element={<HrMyOvertime />} />
                <Route path="attendance" element={<HrAttendance />} />

                {/* Payslip group (H1): HR's own released payslips, the same page as every role */}
                <Route path="my-payslip" element={<MyPayslip />} />
                {/* Payslip group (H2): every employee's released payslip, drafts excluded */}
                <Route path="all-payslips" element={<HrAllPayslips />} />

                <Route path="announcements" element={<HrAnnouncements />} />
                <Route path="user-logs" element={<HrUserLogs />} />
                <Route path="account-settings" element={<HrAccountSettings />} />

                {/* Scheduling */}
                <Route path="schedule-templates" element={<HrScheduleTemplates />} />
                <Route path="schedule-requests" element={<HrScheduleRequests />} />
                <Route path="employee-schedules" element={<HrEmployeeSchedules />} />
                <Route path="my-schedule" element={<HrMySchedule />} />

                {hrPages
                  .filter((page) => !hrBuiltPaths.has(page.path))
                  .map((page) => (
                    <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                  ))}
              </Route>
            </Route>

            {/* Head panel (pages not built yet show "coming soon") */}
            <Route element={<RequireAuth roles={['head']} />}>
              <Route path="/head" element={<HeadLayout />}>
                <Route index element={<HeadDashboard />} />

                {/* Scheduling */}
                <Route path="schedule-requests" element={<HeadScheduleRequests />} />
                <Route path="my-schedule" element={<HeadMySchedule />} />

                {/* Leave Management */}
                <Route path="my-leave" element={<HeadMyLeave />} />
                <Route path="leave-endorsements" element={<HeadLeaveEndorsements />} />

                {/* Overtime */}
                <Route path="my-overtime" element={<HeadMyOvertime />} />
                <Route path="overtime-endorsements" element={<HeadOvertimeEndorsements />} />

                {/* Manage 201 Files */}
                <Route path="my-201-file" element={<HeadMyPersonnelFile />} />

                {/* Payslip (K1): the head's own released payslips only */}
                <Route path="my-payslip" element={<MyPayslip />} />

                {/* Manage Announcement */}
                <Route path="announcements" element={<HeadAnnouncements />} />

                {/* Account Settings */}
                <Route path="account-settings" element={<HeadAccountSettings />} />

                {headPages
                  .filter((page) => !headBuiltPaths.has(page.path))
                  .map((page) => (
                    <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                  ))}
              </Route>
            </Route>

            {/* Employee portal (pages not built yet show "coming soon") */}
            <Route element={<RequireAuth roles={['employee']} />}>
              <Route path="/employee" element={<EmployeeLayout />}>
                <Route index element={<EmployeeDashboard />} />

                {/* Leave Management */}
                <Route path="my-leave" element={<EmployeeMyLeave />} />

                {/* Overtime */}
                <Route path="my-overtime" element={<EmployeeMyOvertime />} />

                {/* View Schedule */}
                <Route path="my-schedule" element={<EmployeeMySchedule />} />

                                {/* Manage 201 Files */}
                <Route path="my-201-file" element={<EmployeeMyPersonnelFile />} />

                {/* Payslip (E1): the employee's own released payslips */}
                <Route path="my-payslip" element={<MyPayslip />} />

                {/* Account Settings */}
                <Route path="account-settings" element={<EmployeeAccountSettings />} />

                {employeePages
                  .filter((page) => !employeeBuiltPaths.has(page.path))
                  .map((page) => (
                    <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                  ))}
              </Route>
            </Route>

            {/* Payroll portal (F1): the employee pages + the Payslip group + the Payroll group.
                Payroll pages not built yet show "coming soon" (see payrollPages). */}
            <Route element={<RequireAuth roles={['payroll']} />}>
              <Route path="/payroll" element={<PayrollLayout />}>
                <Route index element={<PayrollHome />} />

                {/* Same pages as an Employee (the backend lets Payroll use the /employee routes) */}
                <Route path="my-leave" element={<EmployeeMyLeave />} />
                <Route path="my-overtime" element={<EmployeeMyOvertime />} />
                <Route path="my-schedule" element={<EmployeeMySchedule />} />
                <Route path="my-201-file" element={<EmployeeMyPersonnelFile />} />
                <Route path="account-settings" element={<EmployeeAccountSettings />} />

                {/* Scheduling: a Payroll user who heads a department / unit section files schedule requests for HR */}
                <Route path="schedule-requests" element={<PayrollScheduleRequests />} />

                {/* Payslip group (P8): Payroll's own released payslips, the same page as every role */}
                <Route path="my-payslip" element={<MyPayslip />} />
                {/* Payslip group (P9): every employee's payslip, drafts included, batch generate and reprint */}
                <Route path="all-payslips" element={<PayrollAllPayslips />} />

                {/* Payroll group pages that are built */}
                <Route path="holidays" element={<PayrollHolidays />} />
                <Route path="tables" element={<PayrollTablesView />} />
                <Route path="pay-profiles" element={<PayProfiles />} />
                <Route path="pay-profiles/:employeeId" element={<PayProfileDetail />} />
                <Route path="periods" element={<PayrollPeriods />} />
                <Route path="periods/:periodId" element={<PayrollPeriodDetail />} />
                <Route path="attendance-summaries" element={<AttendanceSummaries />} />
                <Route path="adjustments" element={<Adjustments />} />
                <Route path="deductions" element={<Deductions />} />
                {/* P6: Payroll Run (readiness check, compute, review, hold, submit for approval) */}
                <Route path="run" element={<PayrollRun />} />
                <Route path="run/:periodId" element={<PayrollRun />} />
                {/* P10: Payroll Reports (register, contributions, deductions, overtime, release list, history) */}
                <Route path="reports" element={<PayrollReports />} />
                {/* P11: Payroll Dashboard (current period, totals, items blocking the run, recent runs) */}
                <Route path="dashboard" element={<PayrollDashboard />} />
                {/* P12: Payroll Activity Log (payroll actions by period, employee, user and action) */}
                <Route path="activity-log" element={<PayrollActivityLog />} />

                {/* Payroll pages not built yet (none left, see payrollPages) */}
                {payrollPages.map((page) => (
                  <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                ))}
              </Route>
            </Route>

            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </ToastProvider>
      </AuthProvider>
    </BrowserRouter>
  );
}