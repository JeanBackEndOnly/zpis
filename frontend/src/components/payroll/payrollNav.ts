import {
  Banknote,
  CalendarClock,
  CalendarDays,
  Clock,
  FolderOpen,
  LayoutDashboard,
  UserCog,
  Wallet,
} from 'lucide-react';
import type { NavItem } from '../admin/adminNav';

/**
 * Sidebar for the Payroll role.
 * Payroll staff are normal employees who also do payroll, so the menu is:
 *   the Employee menu + the Payslip group + the Payroll group.
 */
export const payrollNav: NavItem[] = [
  { label: 'Dashboard', icon: LayoutDashboard, to: '/payroll', end: true },
  { label: 'Leave Management', icon: CalendarDays, to: '/payroll/my-leave' },
  { label: 'My Overtime', icon: Clock, to: '/payroll/my-overtime' },
  { label: 'My Schedule', icon: CalendarClock, to: '/payroll/my-schedule' },
  { label: 'My 201 File', icon: FolderOpen, to: '/payroll/my-201-file' },
  {
    label: 'Payslip',
    icon: Wallet,
    children: [
      { label: 'My Payslip', to: '/payroll/my-payslip' }, // P8
      { label: 'All Payslips', to: '/payroll/all-payslips' }, // P9
    ],
  },
  {
    label: 'Payroll',
    icon: Banknote,
    children: [
      { label: 'Payroll Dashboard', to: '/payroll/dashboard' }, // P11
      { label: 'Payroll Periods', to: '/payroll/periods' }, // P2
      { label: 'Payroll Run', to: '/payroll/run' }, // P6
      { label: 'Pay Profiles and Rates', to: '/payroll/pay-profiles' }, // P1
      { label: 'Adjustments', to: '/payroll/adjustments' }, // P4
      { label: 'Deductions and Loans', to: '/payroll/deductions' }, // P4
      { label: 'Holidays', to: '/payroll/holidays' }, // A2
      { label: 'Rate and Contribution Tables', to: '/payroll/tables' }, // A3 (view only)
      { label: 'Payroll Reports', to: '/payroll/reports' }, // P10
      { label: 'Payroll Activity Log', to: '/payroll/activity-log' }, // P12
    ],
  },
  { label: 'Account Settings', icon: UserCog, to: '/payroll/account-settings' },
];

/**
 * Payroll pages that are NOT built yet. They show "coming soon" until their step is done.
 * When you build one, remove it from this list and add its real <Route> in App.tsx.
 */
export const payrollPages: { path: string; title: string }[] = [
  { path: 'my-payslip', title: 'My Payslip' },
  { path: 'all-payslips', title: 'All Payslips' },
  { path: 'dashboard', title: 'Payroll Dashboard' },
  { path: 'periods', title: 'Payroll Periods' },
  { path: 'run', title: 'Payroll Run' },
  { path: 'pay-profiles', title: 'Pay Profiles and Rates' },
  { path: 'adjustments', title: 'Adjustments' },
  { path: 'deductions', title: 'Deductions and Loans' },
  { path: 'holidays', title: 'Holidays' },
  { path: 'tables', title: 'Rate and Contribution Tables' },
  { path: 'reports', title: 'Payroll Reports' },
  { path: 'activity-log', title: 'Payroll Activity Log' },
];