import { api } from './api';

/** Lấy data từ envelope status/message/data của backend hiện tại. */
const unwrap = async (request) => {
  const response = await request;
  if (response.status !== 'success') {
    const err = new Error(response.message || `Yêu cầu thất bại (status=${response.status})`);
    err.errors = response.errors ?? null;
    err.code = response.errors?.code ?? null;
    throw err;
  }
  return response.data;
};

export const planService = {
  explore: async (filters = {}) => {
    const params = new URLSearchParams(
      Object.entries(filters).filter(([, value]) => value !== '' && value !== null && value !== undefined),
    );
    const queryString = params.toString();
    const query = queryString ? `?${queryString}` : '';
    return unwrap(api.get(`/plans${query}`));
  },
  create: (payload) => {
    const headers = payload?.idempotency_key
      ? { 'Idempotency-Key': String(payload.idempotency_key) }
      : undefined;
    return unwrap(api.post('/plans', payload, headers ? { headers } : {}));
  },
  mine: (filters = {}) => {
    const params = new URLSearchParams(
      Object.entries(filters).filter(([, value]) => value !== '' && value !== null && value !== undefined),
    );
    return unwrap(api.get(`/plans/mine${params.size ? `?${params.toString()}` : ''}`));
  },
  previewInvite: (inviteCode) => unwrap(api.post('/plans/invite-preview', { invite_code: inviteCode })),
  requestToJoin: (inviteCode) => unwrap(api.post('/plans/join', { invite_code: inviteCode })),
  cancelJoinRequest: (id) => unwrap(api.delete(`/plans/${id}/join-request`)),
  leave: (id) => unwrap(api.delete(`/plans/${id}/membership`)),
  approveMember: (planId, memberId) => unwrap(api.post(`/plans/${planId}/members/${memberId}/approve`, {})),
  rejectMember: (planId, memberId) => unwrap(api.post(`/plans/${planId}/members/${memberId}/reject`, {})),
  members: (planId) => unwrap(api.get(`/plans/${planId}/members`)),
  removeMember: (planId, memberId) => unwrap(api.delete(`/plans/${planId}/members/${memberId}`)),
  detail: (id) => unwrap(api.get(`/plans/${id}`)),
  update: (id, payload) => unwrap(api.put(`/plans/${id}`, payload)),
  remove: (id) => unwrap(api.delete(`/plans/${id}`)),
  setVisibility: (id, visibility) => unwrap(api.put(`/plans/${id}/visibility`, { visibility })),
  uploadPhoto: (id, file) => {
    const form = new FormData();
    form.append('photo', file);
    return unwrap(api.upload(`/plans/${id}/photo`, form));
  },
  cost: (id) => unwrap(api.get(`/plans/${id}/cost`)),
  actualExpenses: (id) => unwrap(api.get(`/plans/${id}/expenses`)),
  updateExpenseShare: (planId, shareId, payload) => unwrap(api.put(`/plans/${planId}/expenses/shares/${shareId}`, payload)),
  updateItemActualCost: (planId, itemId, payload) => unwrap(api.put(`/plans/${planId}/expenses/items/${itemId}`, payload)),
  splitItemEvenly: (planId, itemId, payload = {}) => unwrap(api.post(`/plans/${planId}/expenses/items/${itemId}/split-equal`, payload)),
  createCustomExpense: (planId, payload) => unwrap(api.post(`/plans/${planId}/expenses/custom`, payload)),
  updateCustomExpense: (planId, customId, payload) => unwrap(api.put(`/plans/${planId}/expenses/custom/${customId}`, payload)),
  deleteCustomExpense: (planId, customId) => unwrap(api.delete(`/plans/${planId}/expenses/custom/${customId}`)),
  splitCustomExpense: (planId, customId, payload) => unwrap(api.post(`/plans/${planId}/expenses/custom/${customId}/split-equal`, payload)),
  like: (id) => unwrap(api.post(`/plans/${id}/likes`, {})),
  unlike: (id) => unwrap(api.delete(`/plans/${id}/likes`)),
  save: (id) => unwrap(api.post(`/plans/${id}/saves`, {})),
  unsave: (id) => unwrap(api.delete(`/plans/${id}/saves`)),
  share: (id) => unwrap(api.post(`/plans/${id}/shares`, {})),
  copy: (id) => unwrap(api.post(`/plans/${id}/copy`, {})),
  upgrade: (id) => unwrap(api.post(`/plans/${id}/upgrade`, {})),
  comments: (id, page = 1) => unwrap(api.get(`/plans/${id}/comments?page=${page}`)),
  createComment: (id, payload) => unwrap(api.post(`/plans/${id}/comments`, payload)),
  deleteComment: (commentId) => unwrap(api.delete(`/plan-comments/${commentId}`)),
  reportComment: (commentId, payload) => unwrap(api.post(`/plan-comments/${commentId}/report`, payload)),

  addRoute: (planId, payload) => unwrap(api.post(`/plans/${planId}/routes`, payload)),
  updateRoute: (routeId, payload) => unwrap(api.put(`/routes/${routeId}`, payload)),
  removeRoute: (routeId) => unwrap(api.delete(`/routes/${routeId}`)),
  reorderRoutes: (planId, ids) => unwrap(api.post(`/plans/${planId}/routes/reorder`, { ids })),
  recalculateRouteDistance: (routeId) => unwrap(api.post(`/routes/${routeId}/recalculate-distance`, {})),

  addItem: (routeId, payload) => unwrap(api.post(`/routes/${routeId}/items`, payload)),
  updateItem: (itemId, payload) => unwrap(api.put(`/route-items/${itemId}`, payload)),
  moveItem: (itemId, payload) => unwrap(api.post(`/route-items/${itemId}/move`, payload)),
  removeItem: (itemId) => unwrap(api.delete(`/route-items/${itemId}`)),
  reorder: (routeId, ids) => unwrap(api.post(`/routes/${routeId}/items/reorder`, { ids })),
};
