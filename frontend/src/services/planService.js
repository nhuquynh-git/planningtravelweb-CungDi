import { api } from './api';

/** Lấy data từ envelope status/message/data của backend hiện tại. */
const unwrap = async (request) => {
  const response = await request;
  if (response.status !== 'success') throw new Error(response.message || `Yêu cầu thất bại (status=${response.status})`);
  return response.data;
};

export const planService = {
  explore: async () => (await unwrap(api.get('/plans'))).plans ?? [],
  create: (payload) => unwrap(api.post('/plans', payload)),
  mine: async () => (await unwrap(api.get('/plans/mine'))).plans ?? [],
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

  addRoute: (planId, payload) => unwrap(api.post(`/plans/${planId}/routes`, payload)),
  updateRoute: (routeId, payload) => unwrap(api.put(`/routes/${routeId}`, payload)),
  removeRoute: (routeId) => unwrap(api.delete(`/routes/${routeId}`)),

  addItem: (routeId, payload) => unwrap(api.post(`/routes/${routeId}/items`, payload)),
  updateItem: (itemId, payload) => unwrap(api.put(`/route-items/${itemId}`, payload)),
  removeItem: (itemId) => unwrap(api.delete(`/route-items/${itemId}`)),
  reorder: (routeId, ids) => unwrap(api.post(`/routes/${routeId}/items/reorder`, { ids })),
};
