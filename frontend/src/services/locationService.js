import { api } from './api';

export const locationService = {
  search: async (query) => {
    if (!query.trim()) return [];
    const response = await api.get(`/locations/search?q=${encodeURIComponent(query)}`);
    if (response.status !== 'success') throw new Error(response.message || 'Tìm địa điểm thất bại');
    return response.data.locations ?? [];
  },
};
