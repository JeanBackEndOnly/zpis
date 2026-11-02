import {
  CalendarClock,
  CalendarDays,
  Clock,
  FolderOpen,
  LayoutDashboard,
  Megaphone,
  UserCog,
  Wallet,
} from 'lucide-react';
import type { NavItem } from '../admin/adminNav';

/**
 * Sidebar for the Head role (Role-Permission Matrix).
 * Payslip (K1) shows the head's OWN released payslips only: a head endorses leave and overtime
 * but never sees the pay of the people in the department.
 */
export const headNav: NavItem[] = [
  { label: 'Dashboard', icon: LayoutDashboard, to: '/head', end: true },
  {
    label: 'Scheduling',
    icon: CalendarClock,
    children: [
      { label: 'Schedule Requests', to: '/head/schedule-requests' },
      { label: 'My Schedule', to: '/head/my-schedule' },
    ],
  },
  {
    label: 'Leave Management',
    icon: CalendarDays,
    children: [
      { label: 'My Leave', to: '/head/my-leave' },
      { label: 'Endorse Leave', to: '/head/leave-endorsements' },
    ],
  },
  {
    label: 'Overtime',
    icon: Clock,
    children: [
      { label: 'My Overtime', to: '/head/my-overtime' },
      { label: 'Endorse Overtime', to: '/head/overtime-endorsements' },
    ],
  },
  { label: 'My 201 File', icon: FolderOpen, to: '/head/my-201-file' },
  { label: 'Payslip', icon: Wallet, to: '/head/my-payslip' },
  { label: 'Announcements', icon: Megaphone, to: '/head/announcements' },
  { label: 'Account Settings', icon: UserCog, to: '/head/account-settings' },
];

/** Every Head page. Pages listed in headBuiltPaths (App.tsx) are real; the rest are still "coming soon". */
export const headPages: { path: string; title: string }[] = [
  { path: 'schedule-requests', title: 'Schedule Requests' },
  { path: 'my-schedule', title: 'My Schedule' },
  { path: 'my-leave', title: 'My Leave' },
  { path: 'leave-endorsements', title: 'Endorse Leave' },
  { path: 'my-overtime', title: 'My Overtime' },
  { path: 'overtime-endorsements', title: 'Endorse Overtime' },
  { path: 'my-201-file', title: 'My 201 File' },
  { path: 'my-payslip', title: 'Payslip' },
  { path: 'announcements', title: 'Announcements' },
  { path: 'account-settings', title: 'Account Settings' },
];