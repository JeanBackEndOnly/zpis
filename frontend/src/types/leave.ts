import type { ApiResponse, PaginatedResponse } from './api';

export type LeaveType = 'vacation_leave' | 'sick_leave' | 'special_leave' | 'others_leave';

// Values match the leave_details.leave_status enum on the backend
export type LeaveStatus =
  | 'pending'
  | 'approve'
  | 'disapproved'
  | 'cancellation_requested'
  | 'cancelled';

export interface LeaveDate {
  id: number;
  leave_id: number;
  leave_date: string; // "YYYY-MM-DD"
}

export interface LeaveRequest {
  id: number;
  employee_id: number;
  leave_type: LeaveType;
  others_specify: string | null;
  purpose: string;
  number_of_days: number;
  contact: string;
  section_head: string | null;
  department_head: string | null;
  request_date: string; // "YYYY-MM-DD"
  leave_status: LeaveStatus;
  leave_dates: LeaveDate[];
  review_remark?: string | null;
  cancel_reason?: string | null;
  // Optional Head endorsement (a recommendation to HR, it does not change leave_status)
  endorsed_by?: number | null;
  endorsed_at?: string | null;
  endorse_remark?: string | null;
  endorser?: { id: number; first_name: string; last_name: string } | null;
  // Only returned by the Head endorsement endpoints: true when this Head can endorse the request now
  can_endorse?: boolean;
  // Only returned by the admin endpoints: true when the logged-in user filed this request
  is_own?: boolean;
  // Only returned by the admin endpoints
  employee_information?: {
    id: number;
    user_id: number;
    employment_id: string;
    user?: {
      id: number;
      first_name: string;
      middle_name: string | null;
      last_name: string;
      suffix: string | null;
      email: string;
    } | null;
    department?: { id: number; department_name: string } | null;
    unit_section?: { id: number; unit_section_name: string } | null;
  } | null;
}

// Body of POST /leave-requests (the number of days is counted by the server)
export interface LeaveRequestPayload {
  leave_type: LeaveType;
  others_specify: string | null;
  purpose: string;
  dates: string[];
  contact: string;
  section_head: string | null;
  department_head: string | null;
}

export type LeaveCounts = Record<LeaveStatus, number>;

// GET /admin/leave-details also returns the number of requests per status
export interface LeaveListResponse extends ApiResponse<PaginatedResponse<LeaveRequest>> {
  counts: LeaveCounts;
}

// GET /head/leave-endorsements returns the number of requests per filter tab
export type EndorsementFilter = 'to_endorse' | 'endorsed' | 'all';

export type EndorsementCounts = Record<EndorsementFilter, number>;

export interface LeaveEndorsementListResponse extends ApiResponse<PaginatedResponse<LeaveRequest>> {
  counts: EndorsementCounts;
}

export interface LeaveRequestPayload {
  leave_type: LeaveType;
  others_specify: string | null;
  purpose: string;
  dates: string[];
  contact: string;
  section_head: string | null;
  department_head: string | null;
  medical_proof: File | null; // <-- add this
}