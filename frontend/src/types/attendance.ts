export type AttendanceAction = 'time_in' | 'time_out' | 'already_in' | 'already_done';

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