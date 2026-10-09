import {
  Archive,
  CalendarCheck,
  CalendarClock,
  CalendarDays,
  ClipboardList,
  Clock,
  Fingerprint,
  FolderOpen,
  LayoutDashboard,
  Megaphone,
  Settings2,
  UserCog,
  Users,
  type LucideIcon,
} from 'lucide-react';
import type { UserRole } from '../../types/user';

export interface NavLinkItem {
  label: string;
  icon: LucideIcon;
  to: string;
  end?: boolean;
  roles?: UserRole[]; // who sees this item (default: admin only)
}

export interface NavGroupItem {
  label: string;
  icon: LucideIcon;
  children: { label: string; to: string }[];
  roles?: UserRole[]; // who sees this group (default: admin only)
}

export type NavItem = NavLinkItem | NavGroupItem;

// Payroll and Payslip are not in the admin part of the Role-Permission Matrix, so they are not listed here.
export const adminNav: NavItem[] = [
  { label: 'Dashboard', icon: LayoutDashboard, to: '/admin', end: true },
  { label: 'Employees', icon: Users, to: '/admin/employees', roles: ['admin', 'hr'] },
  { label: 'Archived Accounts', icon: Archive, to: '/admin/archived-accounts' },
  { label: 'Biometric Verify', icon: Fingerprint, to: '/admin/biometric-verify', roles: ['admin', 'hr'] },
  { label: 'My 201 File', icon: FolderOpen, to: '/admin/my-201-file' },
  { label: 'Personnel 201 Files', icon: FolderOpen, to: '/admin/personnel-201-files' },
  {
    label: 'System Management',
    icon: Settings2,
    children: [
      { label: 'Department', to: '/admin/departments' },
      { label: 'Unit Section', to: '/admin/unit-sections' },
      { label: 'Position', to: '/admin/positions' },
    ],
  },
  { label: 'Leave Management', icon: CalendarDays, to: '/admin/leave-management' },
  { label: 'Overtime', icon: Clock, to: '/admin/overtime', roles: ['admin', 'hr'] },
  {
    label: 'Scheduling',
    icon: CalendarClock,
    children: [
      { label: 'Schedule Template', to: '/admin/schedule-templates' },
      { label: 'Employee Schedule', to: '/admin/employee-schedules' },
      { label: 'Schedule Approvals', to: '/admin/schedule-approvals' },
    ],
  },
  { label: 'Attendance', icon: CalendarCheck, to: '/admin/attendance' },
  { label: 'Announcements', icon: Megaphone, to: '/admin/announcements' },
  { label: 'User Logs', icon: ClipboardList, to: '/admin/audit-logs' },
  { label: 'Account Settings', icon: UserCog, to: '/admin/account-settings' },
];

/** Menu items visible to a role (items without "roles" are admin only). */
export function navForRole(role: UserRole | undefined): NavItem[] {
  return adminNav.filter((item) => (item.roles ?? ['admin']).includes(role as UserRole));
}