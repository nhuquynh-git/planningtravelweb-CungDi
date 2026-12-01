import { api } from './api';

const unwrap = async (request) => {
  const response = await request;
  if (response.status !== 'success') throw new Error(response.message || `Yêu cầu thất bại (status=${response.status})`);
  return response.data;
};

const query = (filters) => {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) params.set(key, value);
  });
  const suffix = params.toString();
  return suffix ? `?${suffix}` : '';
};

export const miniGameService = {
  list: async (filters = {}) => (await unwrap(api.get(`/mini-games${query(filters)}`))).games ?? [],
  random: async (filters = {}) => (await unwrap(api.get(`/mini-games/random${query(filters)}`))).game ?? null,
  detail: (id) => unwrap(api.get(`/mini-games/${id}`)),
  affiliates: async (filters = {}) => (await unwrap(api.get(`/affiliate-links${query(filters)}`))).affiliates ?? [],
};
