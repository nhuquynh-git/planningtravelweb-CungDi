import { api } from './api';

export function countryName(code) {
  try {
    return new Intl.DisplayNames(['vi'], { type: 'region' }).of(code) || code;
  } catch {
    return code;
  }
}

export function cityLabel(city) {
  const name = city.name_vi ? `${city.name_vi} (${city.name})` : city.name;
  return `${name}, ${countryName(city.country_code)}`;
}

export const cityService = {
  search: async (query) => {
    const response = await api.get(`/cities?q=${encodeURIComponent(query)}`);
    if (response.status !== 'success') {
      throw new Error(response.message || 'Không thể tìm thành phố');
    }
    return response.data.cities ?? [];
  },
  get: async (id) => {
    const response = await api.get(`/cities/${id}`);
    if (response.status !== 'success') {
      throw new Error(response.message || 'Không thể tải thành phố');
    }
    return response.data.city;
  },
};
