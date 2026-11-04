import {
  CalendarCheck,
  CalendarClock,
  CalendarDays,
  ClipboardCheck,
  ClipboardList,
  Clock,
  Fingerprint,
  Flag,
  FileText,
  FolderOpen,
  LayoutDashboard,
  Megaphone,
  Settings2,
  SlidersHorizontal,
  Table2,
  UserCog,
  Users,
  Wallet,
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

/**
 * Admin sidebar, in the order of "Navigation Requirements by Role" (section 3).
 * - Payroll items are added one step at a time. Done: Payroll Settings (A1), Holidays (A2), Payroll Tables (A3),
 *   Payroll Approvals (A4), My Payslip (A5), All Payslips (A6) and Payroll Reports, read only (A7).
 * - "201 Files" holds My 201 File (the admin's own file) and Employee 201 Documents (any employee).
 * - Scheduling: the admin views every schedule. If the admin heads a department / unit section, the schedule is
 *   filed under "My Schedule Requests" and HR approves it (the admin never assigns schedules directly).
 * - Biometric Verify is not in the matrix (open question in section 8), so it is kept as it was.
 */
export const adminNav: NavItem[] = [
  { label: 'Dashboard', icon: LayoutDashboard, to: '/admin', end: true },
  {
    label: 'Manage Accounts',
    icon: Users,
    roles: ['admin', 'hr'],
    children: [
      { label: 'Accounts', to: '/admin/employees' },
      { label: 'Archived Accounts', to: '/admin/archived-accounts' },
    ],
  },
  {
    label: '201 Files',
    icon: FolderOpen,
    children: [
      { label: 'My 201 File', to: '/admin/my-201-file' },
      { label: 'Employee 201 Documents', to: '/admin/personnel-201-files' },
    ],
  },
  { label: 'Leave Management', icon: CalendarDays, to: '/admin/leave-management' },
  { label: 'Manage Overtime', icon: Clock, to: '/admin/overtime', roles: ['admin', 'hr'] },
  { label: 'Attendance', icon: CalendarCheck, to: '/admin/attendance' },
  {
    label: 'Scheduling',
    icon: CalendarClock,
    children: [
      { label: 'Schedule Template', to: '/admin/schedule-templates' },
      { label: 'Employee Schedule', to: '/admin/employee-schedules' },
      { label: 'My Schedule Requests', to: '/admin/schedule-requests' },
      { label: 'Schedule Approvals', to: '/admin/schedule-approvals' },
      { label: 'My Schedule', to: '/admin/my-schedule' },
    ],
  },
  {
    label: 'System Management',
    icon: Settings2,
    children: [
      { label: 'Department', to: '/admin/departments' },
      { label: 'Unit Section', to: '/admin/unit-sections' },
      { label: 'Position', to: '/admin/positions' },
    ],
  },
  {
    label: 'Payslip',
    icon: Wallet,
    children: [
      { label: 'My Payslip', to: '/admin/my-payslip' }, // A5, admin only
      { label: 'All Payslips', to: '/admin/all-payslips' }, // A6, admin only (released and draft)
    ],
  },
  { label: 'Payroll Approvals', icon: ClipboardCheck, to: '/admin/payroll-approvals' }, // A4, admin only
  { label: 'Payroll Settings', icon: SlidersHorizontal, to: '/admin/payroll-settings' }, // A1, admin only
  { label: 'Holidays', icon: Flag, to: '/admin/holidays' }, // A2, admin only (Payroll has its own copy in its menu)
  { label: 'Payroll Tables', icon: Table2, to: '/admin/payroll-tables' }, // A3, admin only (Payroll sees them view only)
  { label: 'Payroll Reports', icon: FileText, to: '/admin/payroll-reports' }, // A7, admin only (read only, exports are logged)
  { label: 'Manage Announcement', icon: Megaphone, to: '/admin/announcements' },
  { label: 'User Logs / Audit Log', icon: ClipboardList, to: '/admin/audit-logs' },
  { label: 'Biometric Verify', icon: Fingerprint, to: '/admin/biometric-verify', roles: ['admin', 'hr'] },
  { label: 'Account Settings', icon: UserCog, to: '/admin/account-settings' },
];

/** Menu items visible to a role (items without "roles" are admin only). */
export function navForRole(role: UserRole | undefined): NavItem[] {
  return adminNav.filter((item) => (item.roles ?? ['admin']).includes(role as UserRole));
}