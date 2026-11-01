export interface DailyBreakdownItem {
  date: string;
  day: string;
  is_scheduled: boolean;
  day_type: string;
  holiday: {
    id: number;
    name: string;
    type: string;
  } | null;
  shift: {
    schedule_from: string;
    schedule_to: string;
  } | null;
  time_in: string | null;
  time_out_am: string | null;
  time_in_pm: string | null;
  time_out: string | null;
  time_in_method: string | null;
  time_out_method: string | null;
  status: string | null;
  is_absent: boolean;
  is_paid_leave: boolean;
  late_minutes: number;
  undertime_minutes: number;
  raw_minutes: number | null;
  break_minutes: number | null;
  regular_minutes: number | null;
  beyond_shift_minutes: number | null;
  worked_minutes: number | null;
  night_minutes: number;
  overtime_minutes: number;
  is_edited: boolean;
  edit_remark: string | null;
  is_locked: boolean;
}

export interface PayrollAttendanceSummaryItem {
  id: number;
  payroll_period_id: number;
  employee_id: number;
  scheduled_days: number;
  present_days: number;
  absent_days: number;
  paid_leave_days: number;
  unpaid_leave_days: number;
  regular_minutes: number;
  late_minutes: number;
  undertime_minutes: number;
  holiday_minutes: number;
  rest_day_minutes: number;
  night_minutes: number;
  approved_overtime_minutes: number;
  daily_breakdown?: DailyBreakdownItem[];
  computed_at: string;
  employee_information?: {
    id: number;
    employment_id: string;
    department?: { id: number; department_name: string };
    unit_section?: { id: number; unit_section_name: string };
    position?: { id: number; position_title: string };
    user?: {
      id: number;
      first_name: string;
      middle_name?: string;
      last_name: string;
      suffix?: string;
    };
  };
}

export interface AttendanceSummariesTotals {
  employees_count: number;
  scheduled_days: number;
  present_days: number;
  absent_days: number;
  paid_leave_days: number;
  unpaid_leave_days: number;
  regular_minutes: number;
  late_minutes: number;
  undertime_minutes: number;
  holiday_minutes: number;
  rest_day_minutes: number;
  night_minutes: number;
  approved_overtime_minutes: number;
}

export interface ReadinessSummary {
  total_active_employees: number;
  attendance_inconsistencies_count: number;
  unreviewed_edits_count: number;
  pending_leave_count: number;
  pending_overtime_count: number;
  missing_schedule_count: number;
  missing_salary_count: number;
  missing_ids_count: number;
  blocking_issues_count: number;
  warnings_count: number;
}

export interface ReadinessIssues {
  attendance_inconsistencies: Array<{
    employee_id: number;
    employee_name: string;
    date: string;
    time_in?: string | null;
    time_out?: string | null;
    issue: string;
  }>;
  unreviewed_edits: Array<{
    employee_id: number;
    employee_name: string;
    date: string;
    edited_by: string;
    edited_at: string;
    edit_remark: string;
  }>;
  pending_leave: Array<{
    leave_id: number;
    employee_id: number;
    employee_name: string;
    leave_type: string;
    leave_status: string;
    dates: string[];
    purpose: string;
  }>;
  pending_overtime: Array<{
    overtime_id: number;
    employee_id: number;
    employee_name: string;
    overtime_date: string;
    hours: number;
    reason: string;
  }>;
  missing_schedule: Array<{
    employee_id: number;
    employee_name: string;
    department?: string;
    issue: string;
  }>;
  missing_salary: Array<{
    employee_id: number;
    employee_name: string;
    department?: string;
    issue: string;
  }>;
  missing_ids: Array<{
    employee_id: number;
    employee_name: string;
    department?: string;
    missing_ids: string[];
    issue: string;
  }>;
}

export interface ReadinessReport {
  period: {
    id: number;
    period_start: string;
    period_end: string;
    status: string;
  };
  is_ready: boolean;
  summary: ReadinessSummary;
  issues: ReadinessIssues;
}