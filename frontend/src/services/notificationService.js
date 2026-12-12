import { api } from './api';

/** Lấy data từ envelope status/message/data của backend hiện tại. */
const unwrap = async (request) => {
  const response = await request;
  if (response.status !== 'success') throw new Error(response.message || `Yêu cầu thất bại (status=${response.status})`);
  return response.data;
};

export const notificationService = {
  list: (params = {}) => {
    const query = new URLSearchParams(
      Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined),
    ).toString();
    return unwrap(api.get(`/notifications${query ? `?${query}` : ''}`));
  },
  unreadCount: async () => (await unwrap(api.get('/notifications/unread-count'))).unread ?? 0,
  markRead: (id) => unwrap(api.post(`/notifications/${id}/read`, {})),
  markAllRead: () => unwrap(api.post('/notifications/read-all', {})),
  adminHide: (planId, reason = '') => unwrap(api.post(`/admin/plans/${planId}/hide`, { reason })),
  adminRestore: (planId) => unwrap(api.post(`/admin/plans/${planId}/restore`, {})),
};
