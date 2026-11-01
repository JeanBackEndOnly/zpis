export interface AttendanceSummary {
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  computed_at: string | null;
  scheduled_days: number;
  present_days: number;
  absent_days: number;
  paid_leave_days: number;
  unpaid_leave_days: number;
  regular_minutes: number;
  late_minutes: number;
  undertime_minutes: number;
  regular_holiday_days: number;
  special_holiday_days: number;
  regular_holiday_minutes: number;
  special_holiday_minutes: number;
  rest_day_minutes: number;
  night_minutes: number;
  overtime_minutes: number;
}

export interface AttendanceSummaryData {
  period: {
    id: number;
    period_start: string;
    period_end: string;
    status: string;
    can_process: boolean;
  };
  summaries: AttendanceSummary[];
  computed_at: string | null;
}

export interface ReadinessIssue {
  code: string;
  message: string;
  severity: 'blocking' | 'warning';
}

export interface ReadinessEmployee {
  employee_id: number;
  employment_id: string | null;
  full_name: string;
  issues: ReadinessIssue[];
}

export interface Readiness {
  ready: boolean;
  employees_checked: number;
  blocking: number;
  warnings: number;
  employees: ReadinessEmployee[];
}