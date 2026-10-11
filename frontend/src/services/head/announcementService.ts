import api from '../../lib/axios';
import type { Announcement, AnnouncementPayload } from '../../types/admin/announcement';
import type { ApiResponse, PaginatedResponse } from '../../types/api';
import type { ListParams } from '../admin/crudService';

const url = '/head/announcements';

// Announcements carry file uploads, so they are sent as multipart form data
function toFormData(payload: AnnouncementPayload, method?: 'PUT') {
  const form = new FormData();
  form.append('announcement_title', payload.announcement_title.trim());
  form.append('announcement_description', payload.announcement_description.trim());
  payload.files.forEach((file) => form.append('announcement_files[]', file));
  payload.removeFileIds.forEach((id) => form.append('remove_file_ids[]', String(id)));
  // Laravel cannot read multipart data on a real PUT, so it is spoofed
  if (method) form.append('_method', method);
  return form;
}

const multipart = { headers: { 'Content-Type': 'multipart/form-data' } };

export const announcementService = {
  list: async (params: ListParams = {}) =>
    (await api.get<ApiResponse<PaginatedResponse<Announcement>>>(url, { params })).data,

  get: async (id: number) => (await api.get<ApiResponse<Announcement>>(`${url}/${id}`)).data,

  create: async (payload: AnnouncementPayload) =>
    (await api.post<ApiResponse<Announcement>>(url, toFormData(payload), multipart)).data,

  update: async (id: number, payload: AnnouncementPayload) =>
    (await api.post<ApiResponse<Announcement>>(`${url}/${id}`, toFormData(payload, 'PUT'), multipart)).data,

  remove: async (id: number) => (await api.delete<ApiResponse<null>>(`${url}/${id}`)).data,
};