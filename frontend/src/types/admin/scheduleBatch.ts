import type { ScheduleTemplate } from './schedule';

export type ScheduleBatchStatus = 'draft' | 'submitted' | 'approved' | 'rejected';

// A user as returned with a schedule request (the User model adds full_name)
interface BatchPerson {
  id: number;
  full_name: string;
  user_role: string;
}

// One employee schedule inside a request
export interface BatchEmployeeSchedule {
  id: number;
  effective_date: string; // "YYYY-MM-DD"
  schedule_date: string | null; // set for per-day shifts
  employee_information?: {
    employment_id: string;
    user?: {
      first_name: string;
      middle_name: string | null;
      last_name: string;
      suffix: string | null;
    } | null;
  } | null;
  schedule_template?: ScheduleTemplate | null;
}

// A schedule request: Draft -> Submitted -> Approved or Rejected
export interface ScheduleBatch {
  id: number;
  department_id: number;
  unit_section_id: number | null;
  period_start: string;
  period_end: string;
  status: ScheduleBatchStatus;
  created_by: number;
  submitted_at: string | null;
  reviewed_by: number | null;
  reviewed_at: string | null;
  review_remark: string | null;
  department?: { id: number; department_name: string } | null;
  unit_section?: { id: number; unit_section_name: string } | null;
  creator?: BatchPerson | null;
  reviewer?: BatchPerson | null;
  employee_schedules_count?: number; // list only
  employee_schedules?: BatchEmployeeSchedule[]; // detail only
  can_review: boolean; // false for your own request, or when HR (not admin) must review it
}