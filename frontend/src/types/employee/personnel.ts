import type { PersonnelFile } from '../admin/personnel';

// GET /employee/personnel-201-file
// Government IDs and salary are HR-only, so the server never sends them to an Employee.
export interface EmployeeOwnRecord {
  id: number; // employee_information id
  user_id: number;
  employment_id: string;
  employment_status: string | null;
  date_hired: string | null; // "YYYY-MM-DD"
  user: {
    id: number;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    suffix: string | null;
    email: string;
    contact: string | null;
  } | null;
  department: { id: number; department_name: string } | null;
  unit_section: { id: number; unit_section_name: string } | null;
  position: { id: number; position_title: string } | null;

  // Editable by the Employee
  contact: string | null;
  houseBlock: string | null;
  street: string | null;
  subdivision: string | null;
  barangay: string | null;
  city_muntinlupa: string | null;
  province: string | null;
  zip_code: string | null;
  emergency_contact_name: string | null;
  emergency_contact_relationship: string | null;
  emergency_contact_number: string | null;
}

export interface EmployeePersonnelFile {
  employee: EmployeeOwnRecord;
  files: PersonnelFile[];
}

// Body of PUT /employee/personnel-201-file: the only fields an Employee may change
export interface EmployeePersonnelPayload {
  contact: string;
  houseBlock: string;
  street: string;
  subdivision: string;
  barangay: string;
  city_muntinlupa: string;
  province: string;
  zip_code: string;
  emergency_contact_name: string;
  emergency_contact_relationship: string;
  emergency_contact_number: string;
}