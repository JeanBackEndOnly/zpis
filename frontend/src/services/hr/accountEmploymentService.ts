import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';

// GET / PUT /hr/account/employment (the signed-in HR user's own record)
export interface OwnEmployment {
  // Read-only (managed by an admin)
  employment_id: string | null;
  employment_status: string | null;
  date_hired: string | null;
  department: string | null;
  unit_section: string | null;
  position: string | null;

  // Editable by the HR user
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
}

export type OwnEmploymentPayload = Record<string, string>;

const url = '/hr/account/employment';

export const accountEmploymentService = {
  get: async () => (await api.get<ApiResponse<OwnEmployment>>(url)).data,

  update: async (payload: OwnEmploymentPayload) =>
    (await api.put<ApiResponse<OwnEmployment>>(url, payload)).data,
};