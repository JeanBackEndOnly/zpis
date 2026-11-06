import type { ApiResponse, PaginatedResponse } from './api';

export type NotificationType =
  // attendance alerts
  | 'missed_time_in'
  | 'missed_time_out'
  | 'early_logout'
  // payroll alerts (steps A4 and X1)
  | 'readiness_issues'
  | 'payroll_submitted'
  | 'payroll_approved'
  | 'payroll_rejected'
  | 'payroll_released'
  | 'payslip_available'
  // scheduled jobs (step X2)
  | 'cutoff_reminder'
  | 'table_expiry'
  | 'backup_failed';

export interface AppNotification {
  id: string;
  type: NotificationType | string | null;
  title: string;
  message: string;
  severity: 'warning' | 'info';
  employee_name: string | null;
  alert_date: string | null;
  // true when the alert is about the signed-in user, false when it is about someone they oversee
  for_self: boolean;
  // set on payroll alerts: the payroll period the alert is about
  payroll_period_id: number | null;
  read_at: string | null;
  created_at: string;
}

export interface NotificationListResponse extends ApiResponse<PaginatedResponse<AppNotification>> {
  unread_count: number;
}

export interface UnreadCountData {
  count: number;
}

export interface UnreadAfterActionData {
  unread_count: number;
}