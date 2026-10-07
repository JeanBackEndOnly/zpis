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