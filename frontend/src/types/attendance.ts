// What the employee chose on the kiosk: the Check-In or the Check-Out button.
// The server decides which of the four daily punches it is (time in AM, time out AM, time in PM, time out PM).
export type AttendanceRequest = 'time_in' | 'time_out';

export type AttendanceAction =
  | 'time_in' // check-in recorded (time in, AM)
  | 'time_out_am' // time out for lunch recorded
  | 'time_in_pm' // check-in after lunch recorded
  | 'time_out' // check-out recorded (end of the day)
  | 'already_in' // already checked in today
  | 'already_done' // already checked out today
  | 'no_check_in' // tried to check out without a check-in
  | 'too_soon'; // scanned right after the last scan

export type AttendanceStatus = 'present' | 'late' | 'leave' | 'absent' | 'undertime';

// Shape returned by POST /attendance/scan/*
export interface AttendanceScanResult {
  matched: boolean;
  action: AttendanceAction | null;
  method: 'fingerprint' | 'face' | null;
  score: number | null;
  employee: { full_name: string; employment_id: string | null } | null;
  attendance: {
    date: string;
    time_in: string | null; // already formatted by the server, e.g. "08:02 AM"
    time_out_am: string | null;
    time_in_pm: string | null;
    time_out: string | null;
    status: AttendanceStatus | null;
  } | null;
}

/* ---------- Admin: attendance logs and DTR (view only) ---------- */

type Method = 'fingerprint' | 'face' | null;

export interface AttendanceLog {
  id: number;
  employee_id: number;
  date: string; // "YYYY-MM-DD"
  time_in: string | null; // first time in of the day, "HH:mm:ss"
  time_out_am: string | null; // time out for lunch
  time_in_pm: string | null; // back from lunch
  time_out: string | null; // last time out of the day
  time_in_method: Method;
  time_out_am_method: Method;
  time_in_pm_method: Method;
  time_out_method: Method;
  attendance_status: AttendanceStatus | null;
  late_minutes: number;
  undertime_minutes: number;
  is_edited: boolean;
  edit_remark: string | null;
  employee_information?: {
    id: number;
    user_id: number;
    employment_id: string;
    user?: {
      id: number;
      first_name: string;
      middle_name: string | null;
      last_name: string;
      suffix: string | null;
    } | null;
    department?: { id: number; department_name: string } | null;
    unit_section?: { id: number; unit_section_name: string } | null;
  } | null;
}

export type AttendanceSummary = Record<AttendanceStatus, number>;

export interface DtrRow {
  date: string;
  day: string; // "Mon"
  time_in: string | null;
  time_out_am: string | null;
  time_in_pm: string | null;
  time_out: string | null;
  time_in_method: Method;
  time_out_method: Method;
  status: AttendanceStatus | null; // null = no log that day
  late_minutes: number;
  undertime_minutes: number;
  raw_minutes: number | null; // time present (the lunch is not included)
  break_minutes: number | null; // the real lunch when both lunch scans exist, else the standard break
  regular_minutes: number | null; // regular hours of the day
  beyond_shift_minutes: number | null; // time logged outside the shift (not paid without an approved request)
  worked_minutes: number | null; // same as regular_minutes
  overtime_minutes: number; // approved overtime requests of that day, in minutes
  is_edited: boolean;
  edit_remark: string | null;
}

export interface DtrTotals {
  days_present: number;
  late_count: number;
  late_minutes: number;
  undertime_count: number;
  undertime_minutes: number;
  leave_days: number;
  worked_minutes: number; // same as regular_minutes
  regular_minutes: number; // regular hours of the period, in minutes
  break_minutes: number; // total break
  beyond_shift_minutes: number; // total time logged outside the shifts
  overtime_minutes: number; // total approved overtime of the period, in minutes
  total_minutes: number; // regular + approved overtime
}

export interface Dtr {
  employee: {
    id: number;
    employment_id: string;
    user?: {
      first_name: string;
      middle_name: string | null;
      last_name: string;
      suffix: string | null;
    } | null;
    department?: { id: number; department_name: string } | null;
    unit_section?: { id: number; unit_section_name: string } | null;
    position?: { id: number; position_title: string } | null;
  };
  date_from: string;
  date_to: string;
  rows: DtrRow[];
  totals: DtrTotals;
}

export interface AttendanceEmployeeOption {
  id: number;
  employment_id: string;
  user?: {
    first_name: string;
    middle_name: string | null;
    last_name: string;
    suffix: string | null;
  } | null;
}

/* ---------- Approved overtime per period (for payroll) ---------- */

export interface OvertimeSummaryRow {
  employee_id: number;
  employment_id: string | null;
  user: {
    first_name: string;
    middle_name: string | null;
    last_name: string;
    suffix: string | null;
  } | null;
  department_name: string | null;
  unit_section_name: string | null;
  requests_count: number; // approved requests in the period
  approved_minutes: number;
  approved_hours: number; // decimal hours, e.g. 3.5
}

export interface OvertimeSummary {
  date_from: string;
  date_to: string;
  rows: OvertimeSummaryRow[];
  totals: {
    employees: number;
    requests: number;
    approved_minutes: number;
    approved_hours: number;
  };
}