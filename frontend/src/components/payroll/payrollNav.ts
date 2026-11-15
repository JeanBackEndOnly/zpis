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
  {
    label: 'Scheduling',
    icon: CalendarClock,
    children: [
      { label: 'My Schedule Requests', to: '/payroll/schedule-requests' }, // only works if you head a department / unit section
      { label: 'My Schedule', to: '/payroll/my-schedule' },
    ],
  },
  { label: 'My 201 File', icon: FolderOpen, to: '/payroll/my-201-file' },
  {
    label: 'Payslip',
    icon: Wallet,
    children: [
      { label: 'My Payslip', to: '/payroll/my-payslip' }, // P8 (built)
      { label: 'All Payslips', to: '/payroll/all-payslips' }, // P9 (built)
    ],
  },
  {
    label: 'Payroll',
    icon: Banknote,
    children: [
      { label: 'Payroll Dashboard', to: '/payroll/dashboard' }, // P11 (built)
      { label: 'Payroll Periods', to: '/payroll/periods' }, // P2 (built)
      { label: 'Attendance Summaries', to: '/payroll/attendance-summaries' }, // P3 (built)
      { label: 'Payroll Run', to: '/payroll/run' }, // P6 (built)
      { label: 'Pay Profiles and Rates', to: '/payroll/pay-profiles' }, // P1 (built)
      { label: 'Adjustments', to: '/payroll/adjustments' }, // P4 (built)
      { label: 'Deductions and Loans', to: '/payroll/deductions' }, // P4 (built)
      { label: 'Holidays', to: '/payroll/holidays' }, // A2 (built)
      { label: 'Rate and Contribution Tables', to: '/payroll/tables' }, // A3 (built, view only)
      { label: 'Payroll Reports', to: '/payroll/reports' }, // P10 (built)
      { label: 'Payroll Activity Log', to: '/payroll/activity-log' }, // P12 (built)
    ],
  },
  { label: 'Account Settings', icon: UserCog, to: '/payroll/account-settings' },
];

/**
 * Payroll pages that are NOT built yet. They show "coming soon" until their step is done.
 * When you build one, remove it from this list and add its real <Route> in App.tsx.
 * Every Payroll page is built now, so the list is empty.
 */
export const payrollPages: { path: string; title: string }[] = [];