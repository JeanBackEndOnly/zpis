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

// NEW: Shape returned by GET /attendance/time: the real time, so the kiosk clock does not follow the PC clock
export interface ServerTime {
  timestamp_ms: number; // real time, milliseconds since 1970
  iso: string;
  timezone: string; // e.g. "Asia/Manila"
  verified: boolean; // confirmed by an outside time source
}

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