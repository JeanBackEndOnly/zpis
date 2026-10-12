import type { ApiResponse, PaginatedResponse } from './api';

export type NotificationType = 'missed_time_in' | 'missed_time_out' | 'early_logout';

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