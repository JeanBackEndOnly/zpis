import { CalendarClock, CalendarDays, Clock, FolderOpen, LayoutDashboard, UserCog, Wallet } from 'lucide-react';
import type { NavItem } from '../admin/adminNav';

/** Sidebar for the Employee role (Role-Permission Matrix). Payslip is the only payroll item an Employee gets (E1). */
export const employeeNav: NavItem[] = [
  { label: 'Dashboard', icon: LayoutDashboard, to: '/employee', end: true },
  { label: 'Leave Management', icon: CalendarDays, to: '/employee/my-leave' },
  { label: 'My Overtime', icon: Clock, to: '/employee/my-overtime' },
  { label: 'My Schedule', icon: CalendarClock, to: '/employee/my-schedule' },
  { label: 'My 201 File', icon: FolderOpen, to: '/employee/my-201-file' },
  { label: 'Payslip', icon: Wallet, to: '/employee/my-payslip' },
  { label: 'Account Settings', icon: UserCog, to: '/employee/account-settings' },
];

/** Every Employee page. Pages listed in employeeBuiltPaths (App.tsx) are real; the rest are still "coming soon". */
export const employeePages: { path: string; title: string }[] = [
  { path: 'my-leave', title: 'Leave Management' },
  { path: 'my-overtime', title: 'My Overtime' },
  { path: 'my-schedule', title: 'My Schedule' },
  { path: 'my-201-file', title: 'My 201 File' },
  { path: 'my-payslip', title: 'Payslip' },
  { path: 'account-settings', title: 'Account Settings' },
];