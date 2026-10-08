import api from '../lib/axios';
import type { AccountProfile, ChangePasswordPayload, UpdateProfilePayload } from '../types/account';
import type { ApiResponse } from '../types/api';

export const accountService = {
  profile: async () => (await api.get<ApiResponse<AccountProfile>>('/account/profile')).data,

  updateProfile: async (payload: UpdateProfilePayload) =>
    (await api.put<ApiResponse<AccountProfile>>('/account/profile', payload)).data,

  changePassword: async (payload: ChangePasswordPayload) =>
    (await api.put<ApiResponse<null>>('/account/password', payload)).data,
};