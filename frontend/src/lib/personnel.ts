import type { PersonnelFileType } from '../types/admin/personnel';

export const personnelFileTypeLabels: Record<PersonnelFileType, string> = {
  communication: 'Communication',
  certification: 'Certification',
  training_certificates: 'Training Certificates',
  license_eligibility: 'License / Eligibility',
  academic_credentials: 'Academic Credentials (TOR)',
  prescreening_requirements: 'Pre-screening Requirements (NBI)',
  medical_certificate: 'Medical Certificate',
  employment_contract: 'Employment Contract',
};

export const personnelFileTypes = Object.keys(personnelFileTypeLabels) as PersonnelFileType[];

// Protected documents, flagged with a lock icon (must match Personnel201File::PROTECTED_TYPES)
export const protectedFileTypes: PersonnelFileType[] = [
  'employment_contract',
  'academic_credentials',
  'prescreening_requirements',
  'medical_certificate',
];

// The only types a Head / Employee may replace, edit or remove in their OWN 201 file
// (must match Personnel201File::OWN_EDITABLE_TYPES). Contracts and government IDs / NBI need HR.
export const ownEditableFileTypes: PersonnelFileType[] = [
  'certification',
  'training_certificates',
  'academic_credentials',
  'medical_certificate',
];

export const isProtectedType = (type: PersonnelFileType | '') => type !== '' && protectedFileTypes.includes(type);

// Files the browser can show in a tab; everything else is downloaded
export const canPreview = (extension: string) => ['pdf', 'jpg', 'jpeg', 'png'].includes(extension);