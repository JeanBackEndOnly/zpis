// What the employee chose on the kiosk: the Check-In or the Check-Out button
export type AttendanceRequest = 'time_in' | 'time_out';

export type AttendanceAction =
  | 'time_in' // check-in recorded
  | 'time_out' // check-out recorded
  | 'already_in' // already checked in today
  | 'already_done' // already checked out today
  | 'no_check_in' // tried to check out without a check-in
  | 'too_soon'; // tried to check out right after checking in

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
    time_out: string | null;
    status: AttendanceStatus | null;
  } | null;
}

/* ---------- Admin: attendance logs and DTR (view only) ---------- */

export interface AttendanceLog {
  id: number;
  employee_id: number;
  date: string; // "YYYY-MM-DD"
  time_in: string | null; // "HH:mm:ss"
  time_out: string | null;
  time_in_method: 'fingerprint' | 'face' | null;
  time_out_method: 'fingerprint' | 'face' | null;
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
  time_out: string | null;
  time_in_method: 'fingerprint' | 'face' | null;
  time_out_method: 'fingerprint' | 'face' | null;
  status: AttendanceStatus | null; // null = no log that day
  late_minutes: number;
  undertime_minutes: number;
  worked_minutes: number | null;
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
  worked_minutes: number;
  overtime_minutes: number; // total approved overtime of the period, in minutes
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