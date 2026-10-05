import type { Employee } from './employee';
import type { Department, Position, UnitSection } from './organization';

// Personal info comes from the users table
export interface ProfileUser extends Employee {
  contact: string | null;
  civil_status: string | null;
  citizenship: string | null;
  religion: string | null;
  birthPlace: string | null;
  profile_picture: string | null;
}

export interface SalaryRecord {
  id: number;
  basic_salary: string;
  salary_type: string;
  date_effective: string;
  is_current: boolean;
}

// employee_information row (null until employment details are saved once)
export interface EmploymentInfo {
  id: number;
  user_id: number;
  department_id: number;
  unit_section_id: number | null; // null when the department has no unit sections
  position_id: number;
  employment_id: string;
  employment_status: string;
  date_hired: string;
  sss_no: string | null;
  philhealth_no: string | null;
  pagibig_no: string | null;
  tin_no: string | null;
  houseBlock: string | null;
  street: string | null;
  subdivision: string | null;
  barangay: string | null;
  city_muntinlupa: string | null;
  province: string | null;
  zip_code: string | null;
  department: Department | null;
  unit_section: UnitSection | null;
  position: Position | null;
  current_employment_detail: SalaryRecord | null;
}

export type LeaveType = 'vacation' | 'sick' | 'special' | 'others';

export interface LeaveCreditRow {
  leave_type: LeaveType;
  used: string;
  remaining: string;
}

// Head is an assignment (set in System Management), not a role: shown read-only on the profile
export interface HeadAssignment {
  type: 'department' | 'unit_section';
  id: number;
  name: string;
}

export interface EmployeeProfile {
  user: ProfileUser;
  employment: EmploymentInfo | null;
  leave_credits: LeaveCreditRow[];
  head_of: HeadAssignment[];
}

export interface LeavePayload {
  credits: { leave_type: LeaveType; used: number; remaining: number }[];
}

// One row of the profile's Audit Log tab (GET /admin/employees/{id}/audit-logs)
export interface AuditLogEntry {
  id: number;
  action: string; // created, updated, ...
  section: string; // Personal Information, Employment Details or Leave Details
  actor_name: string;
  actor_role: string | null;
  is_override: boolean;
  reason: string | null;
  old_values: Record<string, string | null>;
  new_values: Record<string, string | null>;
  created_at: string;
}