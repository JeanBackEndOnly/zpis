import api from '../../lib/axios';
import type { BiometricStatus, BiometricType, IdentifyResult } from '../../types/admin/biometrics';
import type { ApiResponse } from '../../types/api';

type StatusResponse = ApiResponse<BiometricStatus>;

// The HR panel (/hr/...) uses the HR endpoints, the admin panel uses the admin ones
const base = () => (window.location.pathname.startsWith('/hr') ? '/hr' : '/admin');

export const biometricService = {
  status: async (userId: number) =>
    (await api.get<StatusResponse>(`${base()}/employees/${userId}/biometrics`)).data,

  // 3 to 5 base64 PNG scans of the same finger
  enrollFingerprint: async (userId: number, samples: string[]) =>
    (await api.post<StatusResponse>(`${base()}/employees/${userId}/biometrics/fingerprint`, { samples, consent: true })).data,

  // 3 to 5 face descriptors (128 numbers each)
  enrollFace: async (userId: number, descriptors: number[][]) =>
    (await api.post<StatusResponse>(`${base()}/employees/${userId}/biometrics/face`, { descriptors, consent: true })).data,

  revoke: async (userId: number, type: BiometricType) =>
    (await api.delete<StatusResponse>(`${base()}/employees/${userId}/biometrics/${type}`)).data,

  identifyFingerprint: async (probe: string) =>
    (await api.post<ApiResponse<IdentifyResult>>(`${base()}/biometrics/identify/fingerprint`, { probe })).data,

  identifyFace: async (descriptor: number[]) =>
    (await api.post<ApiResponse<IdentifyResult>>(`${base()}/biometrics/identify/face`, { descriptor })).data,
};