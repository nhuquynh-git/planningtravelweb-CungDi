import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu nhiệm vụ tân thủ thất bại');
  return response.data;
}

function queryString(values = {}) {
  const params = new URLSearchParams();
  Object.entries(values).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, value);
  });
  return params.toString();
}

export const newbieMissionService = {
  summary: () => api.get('/newbie-mission').then(unwrap),
  recordMinigameView: (id) => api.post(`/newbie-mission/minigames/${id}/view`).then(unwrap),
  adminList: (filters = {}) => api.get(`/admin/newbie-missions?${queryString(filters)}`).then(unwrap),
  review: (userId, status) => api.post(`/admin/newbie-missions/${userId}/review`, { status }).then(unwrap),
  award: (emails) => api.post('/admin/newbie-missions/award', { emails }).then(unwrap),
};
