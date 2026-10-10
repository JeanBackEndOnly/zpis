import api from '../../lib/axios';
import type { ApiResponse } from '../../types/api';

// GET / PUT /admin/account/employment (the signed-in admin's own record)
export interface AdminOwnEmployment {
  // Read-only (changed through Manage Employee Profile)
  employment_id: string | null;
  employment_status: string | null;
  date_hired: string | null;
  department: string | null;
  unit_section: string | null;
  position: string | null;

  // Editable by the admin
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

export type AdminOwnEmploymentPayload = Record<string, string>;

const url = '/admin/account/employment';

export const adminAccountEmploymentService = {
  get: async () => (await api.get<ApiResponse<AdminOwnEmployment>>(url)).data,

  update: async (payload: AdminOwnEmploymentPayload) =>
    (await api.put<ApiResponse<AdminOwnEmployment>>(url, payload)).data,
};