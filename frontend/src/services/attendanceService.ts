import axios, { isAxiosError } from 'axios';
import type { AttendanceRequest, AttendanceScanResult, ServerTime } from '../types/attendance';
import type { ApiResponse } from '../types/api';

// The kiosk page is public, so it uses its own client: no login token is sent,
// and an error here never signs anybody out.
const kioskApi = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api',
  headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
});

const KEY_STORAGE = 'attendance-kiosk-key';

export const kioskKey = {
  get: (): string => {
    try {
      return localStorage.getItem(KEY_STORAGE) ?? '';
    } catch {
      return '';
    }
  },
  set: (value: string) => {
    try {
      localStorage.setItem(KEY_STORAGE, value);
    } catch {
      // storage blocked: the key just has to be entered again next time
    }
  },
};

kioskApi.interceptors.request.use((config) => {
  const key = kioskKey.get();
  if (key) config.headers['X-Kiosk-Key'] = key;
  return config;
});

/** True when the server wants the kiosk access key (ATTENDANCE_KIOSK_KEY) and ours is missing or wrong. */
export function isKioskKeyRequired(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 403 && error.response.data?.code === 'kiosk_key_required';
}

type ScanResponse = ApiResponse<AttendanceScanResult>;

export const attendanceService = {
  // The real time from the server (not the clock of this computer)
  getTime: async (): Promise<ServerTime> => (await kioskApi.get<ApiResponse<ServerTime>>('/attendance/time')).data.data,

  // base64 PNG scan of one finger, for a check-in or a check-out
  scanFingerprint: async (probe: string, action: AttendanceRequest) =>
    (await kioskApi.post<ScanResponse>('/attendance/scan/fingerprint', { probe, action })).data,

  // one face descriptor (128 numbers), for a check-in or a check-out
  scanFace: async (descriptor: number[], action: AttendanceRequest) =>
    (await kioskApi.post<ScanResponse>('/attendance/scan/face', { descriptor, action })).data,
};