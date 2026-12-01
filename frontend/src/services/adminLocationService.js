import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu kiểm duyệt thất bại');
  return response.data;
}

export const adminLocationService = {
  submissions: () => api.get('/admin/locations/submissions').then(unwrap),
  approve: (id) => api.post(`/admin/locations/submissions/${id}/approve`, {}).then(unwrap),
  reject: (id, reason) => api.post(`/admin/locations/submissions/${id}/reject`, { reason }).then(unwrap),
  reports: () => api.get('/admin/location-review-reports').then(unwrap),
  resolveReport: (id, action, note = '') => api.post(`/admin/location-review-reports/${id}/resolve`, { action, note }).then(unwrap),
  chooseCover: (locationId, reviewId) => api.post(`/admin/locations/${locationId}/cover`, { review_id: reviewId }).then(unwrap),
};
