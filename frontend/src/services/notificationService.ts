import api from '../lib/axios';
import type { ApiResponse } from '../types/api';
import type {
  NotificationListResponse,
  UnreadAfterActionData,
  UnreadCountData,
} from '../types/notification';

// Notifications of the signed-in user (every role uses the same endpoints)
export const notificationService = {
  // GET /notifications
  list: async (params?: { per_page?: number; unread?: boolean }) =>
    (
      await api.get<NotificationListResponse>('/notifications', {
        params: { per_page: params?.per_page, unread: params?.unread ? 1 : undefined },
      })
    ).data,

  // GET /notifications/unread-count
  unreadCount: async () => (await api.get<ApiResponse<UnreadCountData>>('/notifications/unread-count')).data,

  // POST /notifications/{id}/read
  markRead: async (id: string) =>
    (await api.post<ApiResponse<UnreadAfterActionData>>(`/notifications/${id}/read`)).data,

  // POST /notifications/read-all
  markAllRead: async () => (await api.post<ApiResponse<UnreadAfterActionData>>('/notifications/read-all')).data,
};