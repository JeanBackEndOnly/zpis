// Shape returned by GET /employee/dashboard (the Employee's "Account Summary")
export interface EmployeeDashboardSummary {
  date: string; // "YYYY-MM-DD"
  has_profile: boolean; // false when no Employment Details are saved yet
  employee: {
    employment_id: string;
    department: string | null;
    unit_section: string | null;
    position: string | null;
  } | null;
  // The Employee's own attendance today (null = no time in yet)
  attendance: {
    time_in: string | null; // "8:44 AM"
    time_out: string | null;
    status: string; // present, late, leave, absent, undertime
    late_minutes: number;
    undertime_minutes: number;
  } | null;
  leave: {
    pending: number;
    approved: number;
    cancellation_requests: number;
    credits: {
      leave_type: 'vacation' | 'sick' | 'special';
      used: number;
      remaining: number;
    }[];
  };
  overtime: {
    pending: number;
    approved: number;
  };
}