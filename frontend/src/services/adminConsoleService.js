import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu quản trị thất bại');
  return response.data;
}

function queryString(filters = {}) {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, value);
  });
  return params.size ? `?${params.toString()}` : '';
}

export const adminConsoleService = {
  dashboard: (filters) => api.get(`/admin/dashboard${queryString(filters)}`).then(unwrap),
  plans: (filters) => api.get(`/admin/plans${queryString(filters)}`).then(unwrap),
  bulkPlans: (ids, action, reason = '') => api.post('/admin/plans/bulk', { ids, action, reason }).then(unwrap),
  hidePlan: (id, reason) => api.post(`/admin/plans/${id}/hide`, { reason }).then(unwrap),
  restorePlan: (id) => api.post(`/admin/plans/${id}/restore`, {}).then(unwrap),
  setOfficial: (id, isOfficial) => api.post(`/admin/plans/${id}/official`, { is_official: isOfficial }).then(unwrap),
  locations: (filters) => api.get(`/admin/locations${queryString(filters)}`).then(unwrap),
  locationDuplicates: () => api.get('/admin/locations/duplicates').then(unwrap),
  bulkLocations: (ids, action) => api.post('/admin/locations/bulk', { ids, action }).then(unwrap),
  users: (filters) => api.get(`/admin/users${queryString(filters)}`).then(unwrap),
  newbieMissions: (filters) => api.get(`/admin/newbie-missions${queryString(filters)}`).then(unwrap),
  reviewNewbieMission: (userId, status) => api.post(`/admin/newbie-missions/${userId}/review`, { status }).then(unwrap),
  awardNewbieMissions: (emails) => api.post('/admin/newbie-missions/award', { emails }).then(unwrap),
  bulkUsers: (ids, action, reason = '') => api.post('/admin/users/bulk', { ids, action, reason }).then(unwrap),
  suspendUser: (id, reason) => api.post(`/admin/users/${id}/suspend`, { reason }).then(unwrap),
  restoreUser: (id) => api.post(`/admin/users/${id}/restore`, {}).then(unwrap),
  setAdminRole: (id, grant) => api.post(`/admin/users/${id}/admin-role`, { grant }).then(unwrap),
  reports: (filters) => api.get(`/admin/reports${queryString(filters)}`).then(unwrap),
  bulkReports: (ids, action, note = '') => api.post('/admin/reports/bulk', { ids, action, note }).then(unwrap),
  resolveReport: (id, action, note) => api.post(`/admin/reports/${id}/resolve`, { action, note }).then(unwrap),
  minigamePosts: (filters) => api.get(`/admin/minigames/posts${queryString(filters)}`).then(unwrap),
  moderateMinigamePost: (id, action) => api.post(`/admin/minigames/posts/${id}/moderate`, { action }).then(unwrap),
  catalog: (filters) => api.get(`/admin/minigames/catalog${queryString(filters)}`).then(unwrap),
  bulkCatalog: (ids, action) => api.post('/admin/minigames/catalog/bulk', { ids, action }).then(unwrap),
  saveCatalog: (data, id) => (id
    ? api.put(`/admin/minigames/catalog/${id}`, data)
    : api.post('/admin/minigames/catalog', data)).then(unwrap),
  uploadCatalogPhoto: (id, file) => {
    const formData = new FormData();
    formData.append('photo', file);
    return api.upload(`/admin/minigames/catalog/${id}/photo`, formData).then(unwrap);
  },
  publishCatalog: (id, isPublished) => api.post(`/admin/minigames/catalog/${id}/publish`, { is_published: isPublished }).then(unwrap),
  affiliates: (filters) => api.get(`/admin/minigames/affiliates${queryString(filters)}`).then(unwrap),
  saveAffiliate: (data, id) => (id
    ? api.put(`/admin/minigames/affiliates/${id}`, data)
    : api.post('/admin/minigames/affiliates', data)).then(unwrap),
  setAffiliateActive: (id, active) => api.post(`/admin/minigames/affiliates/${id}/active`, { active }).then(unwrap),
  audit: (filters) => api.get(`/admin/audit${queryString(filters)}`).then(unwrap),
};
