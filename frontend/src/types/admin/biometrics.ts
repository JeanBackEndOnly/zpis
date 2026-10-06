export interface BiometricInfo {
  enrolled: boolean;
  enrolled_at: string | null;
  enrolled_by: { id: number; name: string } | null;
}

// Shape returned by GET /admin/employees/:id/biometrics
export interface BiometricStatus {
  fingerprint: BiometricInfo;
  face: BiometricInfo;
  consent_at: string | null;
}

export type BiometricType = 'fingerprint' | 'face';

// Shape returned by POST /admin/biometrics/identify/*
export interface IdentifyResult {
  matched: boolean;
  score: number | null;
  employee: {
    id: number;
    full_name: string;
    email: string;
    user_role: string;
    employment_id: string | null;
  } | null;
}