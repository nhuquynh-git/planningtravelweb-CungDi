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
  bulkApproveSubmissions: (ids) => api.post('/admin/locations/submissions/bulk', { ids, action: 'approve' }).then(unwrap),
  pendingReviews: () => api.get('/admin/location-reviews').then(unwrap),
  reviewPhoto: (id) => api.blob(`/admin/location-reviews/${id}/photo`),
  approveReview: (id) => api.post(`/admin/location-reviews/${id}/approve`, {}).then(unwrap),
  rejectReview: (id, reason) => api.post(`/admin/location-reviews/${id}/reject`, { reason }).then(unwrap),
  bulkApproveReviews: (ids) => api.post('/admin/location-reviews/bulk', { ids, action: 'approve' }).then(unwrap),
  reports: () => api.get('/admin/location-review-reports').then(unwrap),
  resolveReport: (id, action, note = '') => api.post(`/admin/location-review-reports/${id}/resolve`, { action, note }).then(unwrap),
  bulkResolveReports: (ids, action) => api.post('/admin/location-review-reports/bulk', { ids, action }).then(unwrap),
  uploadCover: (id, file) => {
    const formData = new FormData();
    formData.append('photo', file);
    return api.upload(`/admin/locations/${id}/cover/upload`, formData).then(unwrap);
  },
  updateLocation: (id, fields) => api.put(`/admin/locations/${id}`, fields).then(unwrap),
  chooseCover: (locationId, reviewId) => api.post(`/admin/locations/${locationId}/cover`, { review_id: reviewId }).then(unwrap),
};
