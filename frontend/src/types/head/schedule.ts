import type { ScheduleBatchStatus } from '../admin/scheduleBatch';

// A shift template the Head can pick for a day
export interface ShiftTemplate {
  id: number;
  schedule_name: string;
  shift: string; // Day, Mid or Night
  schedule_from: string; // "HH:mm"
  schedule_to: string; // "HH:mm"
}

// What the Head heads: whole departments and / or single unit sections
export interface HeadScope {
  departments: { id: number; department_name: string }[];
  units: { id: number; department_id: number; unit_section_name: string }[];
}

export interface ScheduleRequestOptions {
  scope: HeadScope;
  templates: ShiftTemplate[];
}

// A schedule request the Head created
export interface HeadScheduleRequest {
  id: number;
  department_id: number;
  unit_section_id: number | null;
  period_start: string;
  period_end: string;
  status: ScheduleBatchStatus;
  submitted_at: string | null;
  reviewed_at: string | null;
  review_remark: string | null;
  department?: { id: number; department_name: string } | null;
  unit_section?: { id: number; unit_section_name: string } | null;
  reviewer?: { id: number; full_name: string } | null;
  employee_schedules_count?: number;
  can_edit: boolean; // Draft or Rejected
  can_discard: boolean; // Draft only
}

export interface RequestEmployee {
  id: number;
  employment_id: string;
  name: string;
}

// One saved shift: an employee works a template on a date
export interface RequestEntry {
  id: number;
  employee_id: number;
  schedule_id: number;
  schedule_date: string;
}

// GET /head/schedule-requests/{id}
export interface ScheduleRequestDetail {
  batch: HeadScheduleRequest;
  employees: RequestEmployee[];
  templates: ShiftTemplate[];
  entries: RequestEntry[];
}

export interface CreateScheduleRequestPayload {
  department_id: number;
  unit_section_id: number | null;
  period_start: string;
  period_end: string;
}

// schedule_id = null clears that day (OFF)
export interface EntryChange {
  employee_id: number;
  schedule_date: string;
  schedule_id: number | null;
}