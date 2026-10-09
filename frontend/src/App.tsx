import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import AdminLayout from './components/admin/AdminLayout';
import EmployeeLayout from './components/employee/EmployeeLayout';
import { employeePages } from './components/employee/employeeNav';
import HeadLayout from './components/head/HeadLayout';
import { headPages } from './components/head/headNav';
import HrLayout from './components/hr/HrLayout';
import { hrPages } from './components/hr/hrNav';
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
import Accounts from './pages/hr/Accounts';
import HrEmployeeProfiles from './pages/hr/EmployeeProfiles';
import HrEmployeeProfile from './pages/hr/EmployeeProfile';
import HrPersonnel201Files from './pages/hr/Personnel201Files';
import HrEmployeeFiles from './pages/hr/EmployeeFiles';
import HrMyPersonnelFile from './pages/hr/MyPersonnelFile';
import HrDepartments from './pages/hr/Departments';
import HrUnitSections from './pages/hr/UnitSections';
import HrPositions from './pages/hr/Positions';
import HrLeaveRequests from './pages/hr/LeaveRequests';
import HrMyLeave from './pages/hr/MyLeave';
import HrOvertimeRequests from './pages/hr/OvertimeRequests';
import HrMyOvertime from './pages/hr/MyOvertime';

// Modules that are in the menu but not built yet
const comingSoon = [
  { path: 'payroll', title: 'Payroll' },
  { path: 'payslip', title: 'Payslip' },
  // { path: 'announcements', title: 'Announcements' },
];

// HR pages that are already built (they are skipped in the "coming soon" list below)
const hrBuiltPages = ['accounts', 'employees', 'biometric-verify', 'my-201-file', 'personnel-201-files', 'departments', 'unit-sections', 'positions', 'leave-management', 'my-leave', 'overtime', 'my-overtime'];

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
                  <Route path="personnel-201-files" element={<Personnel201Files />} />
                  <Route path="personnel-201-files/:id" element={<EmployeeFiles />} />
                  <Route path="departments" element={<Departments />} />
                  <Route path="unit-sections" element={<UnitSections />} />
                  <Route path="positions" element={<Positions />} />
                  <Route path="schedule-templates" element={<ScheduleTemplates />} />
                  <Route path="employee-schedules" element={<EmployeeSchedules />} />
                  <Route path="leave-management" element={<LeaveManagement />} />
                  <Route path="attendance" element={<Attendance />} />
                  <Route path="announcements" element={<Announcements />} />
                  <Route path="account-settings" element={<AccountSettings />} />
                  {comingSoon.map((page) => (
                    <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                  ))}
                </Route>
              </Route>
            </Route>

            {/* HR panel (built pages first, the rest are coming soon for now) */}
            <Route element={<RequireAuth roles={['hr']} />}>
              <Route path="/hr" element={<HrLayout />}>
                <Route index element={<ComingSoon title="Dashboard" />} />
                <Route path="accounts" element={<Accounts />} />
                <Route path="employees" element={<HrEmployeeProfiles />} />
                <Route path="employees/:id" element={<HrEmployeeProfile />} />
                <Route path="biometric-verify" element={<BiometricVerify />} />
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
                {hrPages
                  .filter((page) => !hrBuiltPages.includes(page.path))
                  .map((page) => (
                    <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                  ))}
              </Route>
            </Route>

            {/* Head panel (all pages are coming soon for now) */}
            <Route element={<RequireAuth roles={['head']} />}>
              <Route path="/head" element={<HeadLayout />}>
                <Route index element={<ComingSoon title="Dashboard" />} />
                {headPages.map((page) => (
                  <Route key={page.path} path={page.path} element={<ComingSoon title={page.title} />} />
                ))}
              </Route>
            </Route>

            {/* Employee portal (all pages are coming soon for now) */}
            <Route element={<RequireAuth roles={['employee']} />}>
              <Route path="/employee" element={<EmployeeLayout />}>
                <Route index element={<ComingSoon title="Dashboard" />} />
                {employeePages.map((page) => (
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