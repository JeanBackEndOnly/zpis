import type { ScheduleBatchStatus } from '../admin/scheduleBatch';

// Shape returned by GET /head/dashboard (the Head's "Account Summary")
export interface HeadDashboardSummary {
  date: string; // "YYYY-MM-DD"
  has_profile: boolean; // false when no Employment Details are saved yet
  employee: {
    employment_id: string;
    department: string | null;
    unit_section: string | null;
    position: string | null;
  } | null;
  // Names of the departments / unit sections this Head heads
  scope: {
    departments: string[];
    units: string[];
  };
  // The Head's own attendance today (null = no time in yet)
  attendance: {
    time_in: string | null; // "8:44 AM"
    time_out: string | null;
    status: string; // present, late, leave, absent, undertime
    late_minutes: number;
    undertime_minutes: number;
  } | null;
  leave: {
    pending: number;
    cancellation_requests: number;
    credits: {
      leave_type: 'vacation' | 'sick' | 'special';
      used: number;
      remaining: number;
    }[];
  };
  overtime: {
    pending: number;
  };
  // Requests of the department / unit this Head heads that still wait for an endorsement
  endorsements: {
    leave: number;
    overtime: number;
  };
  // The Head's own schedule requests, by status
  schedules: Record<ScheduleBatchStatus, number>;
  announcements: {
    id: number;
    title: string;
    posted_by: string | null;
    posted_at: string | null;
  }[];
}