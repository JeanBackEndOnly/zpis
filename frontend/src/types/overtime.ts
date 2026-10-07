import type { ApiResponse, PaginatedResponse } from './api';

// Values match the overtime_details.overtime_status enum on the backend
export type OvertimeStatus = 'pending' | 'approved' | 'disapproved' | 'cancelled';

export interface OvertimeRequest {
  id: number;
  employee_id: number;
  overtime_date: string; // "YYYY-MM-DD"
  start_time: string | null; // "HH:mm:ss"
  end_time: string | null;
  total_hours: number; // calculated by the server
  reason: string | null;
  request_date: string | null; // "YYYY-MM-DD"
  overtime_status: OvertimeStatus;
  review_remark?: string | null;
  cancel_reason?: string | null;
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

// Body of POST /overtime-requests (the hours are calculated by the server)
export interface OvertimePayload {
  overtime_date: string;
  start_time: string; // "HH:mm"
  end_time: string; // "HH:mm"
  reason: string;
}

export type OvertimeCounts = Record<OvertimeStatus, number>;

// GET /admin/overtime-details also returns the number of requests per status
export interface OvertimeListResponse extends ApiResponse<PaginatedResponse<OvertimeRequest>> {
  counts: OvertimeCounts;
}