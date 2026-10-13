// One leave type's credits (read only). Yearly allowance: vacation 10, sick 10, others 10, special 1.
// The days add up every year, so "total" is everything earned so far (used + remaining).
export interface LeaveCreditSummary {
  leave_type: 'vacation' | 'sick' | 'special' | 'others';
  used: number;
  remaining: number;
  total: number;
}

export interface AccountProfile {
  id: number;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  suffix: string | null;
  full_name: string;
  email: string;
  contact: string | null;
  user_role: string;
  status: string;
  employment_id: string | null;
  department: string | null;
  unit_section: string | null;
  position: string | null;
  leave_credits: LeaveCreditSummary[]; // own leave credits, view only
  editable: string[]; // fields this user may change
}

export interface UpdateProfilePayload {
  first_name?: string;
  middle_name?: string;
  last_name?: string;
  suffix?: string;
  email?: string;
  contact?: string;
}

export interface ChangePasswordPayload {
  current_password: string;
  password: string;
  password_confirmation: string;
}