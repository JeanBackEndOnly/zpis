// Shape returned by GET /admin/dashboard
export interface DashboardSummary {
  accounts: {
    total: number;
    active: number;
    archived: number;
    by_role: Record<string, number>;
  };
  leave: {
    pending: number;
    cancellation_requests: number;
  };
  overtime: {
    pending: number;
  };
  attendance: {
    date: string; // "YYYY-MM-DD"
    active_employees: number;
    timed_in: number;
    not_timed_in: number;
    by_status: Record<string, number>; // present, late, leave, absent, undertime
  };
  schedules: {
    awaiting_review: number;
  };
  organization: {
    departments: number;
    unit_sections: number;
    positions: number;
  };
  recent_activity: {
    id: number;
    module: string;
    action: string;
    actor_name: string;
    created_at: string;
  }[];
}