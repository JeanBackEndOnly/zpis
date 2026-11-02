import {
  CalendarCheck,
  CalendarClock,
  CalendarDays,
  Clock,
  Fingerprint,
  FolderOpen,
  KeyRound,
  LayoutDashboard,
  Megaphone,
  ScrollText,
  Settings2,
  UserCog,
  Users,
  Wallet,
} from 'lucide-react';
import type { NavItem } from '../admin/adminNav';

/** Sidebar for the HR role (Role-Permission Matrix). */
export const hrNav: NavItem[] = [
  { label: 'Dashboard', icon: LayoutDashboard, to: '/hr', end: true },
  { label: 'Accounts', icon: KeyRound, to: '/hr/accounts' },
  { label: 'Employee Profiles', icon: Users, to: '/hr/employees' },
  { label: 'Biometric Verify', icon: Fingerprint, to: '/hr/biometric-verify' },
  {
    label: '201 Files',
    icon: FolderOpen,
    children: [
      { label: 'My 201 File', to: '/hr/my-201-file' },
      { label: 'Personnel 201 Files', to: '/hr/personnel-201-files' },
    ],
  },
  {
    label: 'System Management',
    icon: Settings2,
    children: [
      { label: 'Department', to: '/hr/departments' },
      { label: 'Unit Section', to: '/hr/unit-sections' },
      { label: 'Position', to: '/hr/positions' },
    ],
  },
  {
    label: 'Leave Management',
    icon: CalendarDays,
    children: [
      { label: 'Leave Requests', to: '/hr/leave-management' },
      { label: 'My Leave', to: '/hr/my-leave' },
    ],
  },
  {
    label: 'Overtime',
    icon: Clock,
    children: [
      { label: 'Overtime Requests', to: '/hr/overtime' },
      { label: 'My Overtime', to: '/hr/my-overtime' },
    ],
  },
  {
    label: 'Scheduling',
    icon: CalendarClock,
    children: [
      { label: 'Schedule Template', to: '/hr/schedule-templates' },
      { label: 'Schedule Requests', to: '/hr/schedule-requests' },
      { label: 'Employee Schedule', to: '/hr/employee-schedules' },
      { label: 'My Schedule', to: '/hr/my-schedule' },
    ],
  },
  { label: 'Attendance', icon: CalendarCheck, to: '/hr/attendance' },
  {
    label: 'Payslip',
    icon: Wallet,
    children: [
      { label: 'My Payslip', to: '/hr/my-payslip' },
      { label: 'All Payslips', to: '/hr/all-payslips' },
    ],
  },
  { label: 'Announcements', icon: Megaphone, to: '/hr/announcements' },
  { label: 'User Logs', icon: ScrollText, to: '/hr/user-logs' },
  { label: 'Account Settings', icon: UserCog, to: '/hr/account-settings' },
];

/** Every HR page (all "coming soon" for now). Replace an entry with a real page when it is built. */
export const hrPages: { path: string; title: string }[] = [
  { path: 'accounts', title: 'Accounts' },
  { path: 'employees', title: 'Employee Profiles' },
  { path: 'biometric-verify', title: 'Biometric Verify' },
  { path: 'my-201-file', title: 'My 201 File' },
  { path: 'personnel-201-files', title: 'Personnel 201 Files' },
  { path: 'departments', title: 'Department' },
  { path: 'unit-sections', title: 'Unit Section' },
  { path: 'positions', title: 'Position' },
  { path: 'leave-management', title: 'Leave Requests' },
  { path: 'my-leave', title: 'My Leave' },
  { path: 'overtime', title: 'Overtime Requests' },
  { path: 'my-overtime', title: 'My Overtime' },
  { path: 'schedule-templates', title: 'Schedule Template' },
  { path: 'schedule-requests', title: 'Schedule Requests' },
  { path: 'employee-schedules', title: 'Employee Schedule' },
  { path: 'my-schedule', title: 'My Schedule' },
  { path: 'attendance', title: 'Attendance' },
  { path: 'my-payslip', title: 'My Payslip' },
  { path: 'all-payslips', title: 'All Payslips' },
  { path: 'announcements', title: 'Announcements' },
  { path: 'user-logs', title: 'User Logs' },
  { path: 'account-settings', title: 'Account Settings' },
];