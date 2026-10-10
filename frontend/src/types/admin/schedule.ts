import type { ApiResponse } from '../api';

export interface ScheduleTemplate {
  id: number;
  schedule_name: string;
  schedule_from: string; // "HH:mm:ss" from Laravel's time column
  schedule_to: string;
  shift: string;
}

export type ScheduleTemplatePayload = Omit<ScheduleTemplate, 'id'>;

// Shape returned by GET /admin/employee-schedules
export interface EmployeeSchedule {
  id: number;
  employee_id: number;
  schedule_id: number;
  effective_date: string; // "YYYY-MM-DD"
  schedule_date?: string | null; // per-day shift date; when set it is the one day the schedule applies to
  employee_information?: {
    id: number;
    employment_id: string;
    department_id: number;
    unit_section_id: number | null;
    user?: {
      first_name: string;
      middle_name: string | null;
      last_name: string;
      suffix: string | null;
      email: string;
    };
    department?: { department_name: string } | null;
    unit_section?: { unit_section_name: string } | null;
  };
  schedule_template?: ScheduleTemplate;
}

export interface EmployeeSchedulePayload {
  employee_id: number;
  schedule_id: number;
  effective_date: string;
}

export interface EmployeeOption {
  id: number;
  employment_id: string;
  name: string;
  department_id: number;
  unit_section_id: number | null;
  assignable: boolean; // true when the admin heads this employee's department / unit
}

// Departments / unit sections the admin heads (schedules can only be assigned inside these)
export interface ScheduleScopeSummary {
  departments: { id: number; department_name: string }[];
  units: { id: number; department_id: number; unit_section_name: string }[];
}

export interface EmployeeOptionsResponse extends ApiResponse<EmployeeOption[]> {
  incomplete: IncompleteEmployee[];
  scope: ScheduleScopeSummary;
}

// Active user who has not had Employment Details saved yet
export interface IncompleteEmployee {
  user_id: number;
  name: string;
}

// Shape returned by GET /admin/employee-schedules/employees
export interface EmployeeOptionsResponse extends ApiResponse<EmployeeOption[]> {
  incomplete: IncompleteEmployee[];
}

/* ---------- Schedule roster (employees x days board) ---------- */

// A schedule template that appears on the board
export interface RosterSchedule {
  id: number;
  schedule_name: string;
  shift: string;
  time: string; // "8:44 PM - 8:44 AM"
  label: string; // "(3) 8:44 PM - 8:44 AM" (same text as the CSV)
}

export interface RosterRow {
  employee_id: number;
  employment_id: string;
  name: string; // "BAGUIO, JULIUS V."
  department: string | null;
  unit_section: string | null;
  cells: (number | null)[]; // one per date: schedule template id, or null = OFF
}

// Shape returned by GET /admin/employee-schedules/roster
export interface Roster {
  label: string; // "All Departments"
  date_from: string;
  date_to: string;
  dates: string[]; // "YYYY-MM-DD"
  schedules: RosterSchedule[];
  rows: RosterRow[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}