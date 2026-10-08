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