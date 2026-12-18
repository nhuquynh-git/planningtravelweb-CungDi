import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu kiểm duyệt thất bại');
  return response.data;
}

export const adminLocationService = {
  pendingCounts: () => api.get('/admin/locations/pending-counts').then(unwrap),
  submissions: () => api.get('/admin/locations/submissions').then(unwrap),
  approve: (id, fields, photo) => {
    const form = new FormData();
    Object.entries(fields).forEach(([key, value]) => form.append(key, value));
    if (photo) form.append('photo', photo);
    return api.upload(`/admin/locations/submissions/${id}/approve`, form).then(unwrap);
  },
  reject: (id, reason) => api.post(`/admin/locations/submissions/${id}/reject`, { reason }).then(unwrap),
  pendingReviews: () => api.get('/admin/location-reviews').then(unwrap),
  reviewPhoto: (id) => api.blob(`/admin/location-reviews/${id}/photo`),
  approveReview: (id) => api.post(`/admin/location-reviews/${id}/approve`, {}).then(unwrap),
  rejectReview: (id, reason) => api.post(`/admin/location-reviews/${id}/reject`, { reason }).then(unwrap),
  reports: () => api.get('/admin/location-review-reports').then(unwrap),
  resolveReport: (id, action, note = '') => api.post(`/admin/location-review-reports/${id}/resolve`, { action, note }).then(unwrap),
  chooseCover: (locationId, reviewId) => api.post(`/admin/locations/${locationId}/cover`, { review_id: reviewId }).then(unwrap),
};
