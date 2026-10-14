export type PersonnelFileType =
  | 'communication'
  | 'certification'
  | 'training_certificates'
  | 'license_eligibility'
  | 'academic_credentials'
  | 'prescreening_requirements'
  | 'medical_certificate'
  | 'employment_contract';

// A person's name as returned for uploader / remover (the User model adds full_name)
interface PersonnelActor {
  id: number;
  full_name: string;
}

// An older version of a document (kept when the file is replaced)
export interface PersonnelFileVersion {
  id: number;
  file_name: string;
  extension: string;
  created_at: string;
  uploader?: PersonnelActor | null;
}

export interface PersonnelFile {
  id: number;
  employee_id: number;
  file_name: string;
  file_type: PersonnelFileType;
  extension: string; // "pdf", "jpg", ...
  is_protected: boolean; // contracts, TOR, NBI / government IDs, medical: flagged with a lock icon
  own_editable?: boolean; // Head / Employee own files only: the owner may replace, edit or remove it
  replaced_by_id: number | null;
  created_at: string;
  updated_at: string;
  uploader?: PersonnelActor | null;
  // Current documents only
  version_number?: number; // 1 = never replaced
  versions?: PersonnelFileVersion[]; // older versions, oldest first
  // Removed documents only
  deleted_at?: string | null;
  delete_reason?: string | null;
  remover?: PersonnelActor | null;
}

interface PersonnelUser {
  id: number;
  first_name: string;
  middle_name: string | null;
  last_name: string;
  suffix: string | null;
  email: string;
}

// One row of GET /admin/personnel-201-files
export interface PersonnelEmployee {
  id: number; // employee_information id
  user_id: number;
  employment_id: string;
  personnel_files_count: number;
  user?: PersonnelUser | null;
  department?: { id: number; department_name: string } | null;
  unit_section?: { id: number; unit_section_name: string } | null;
  position?: { id: number; position_title: string } | null;
}

// GET /admin/personnel-201-files/employee/{id}
export interface PersonnelEmployeeFiles {
  employee: PersonnelEmployee;
  files: PersonnelFile[];
  removed: PersonnelFile[];
}