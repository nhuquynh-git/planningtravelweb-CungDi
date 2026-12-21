import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu địa điểm thất bại');
  return response.data;
}

function queryString(values) {
  const params = new URLSearchParams();
  Object.entries(values).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') params.set(key, value);
  });
  return params.toString();
}

export const locationService = {
  search: async (query) => {
    if (!query.trim()) return [];
    return unwrap(await api.get(`/locations/search?q=${encodeURIComponent(query)}`)).locations ?? [];
  },
  searchSuggestion: async (query) => {
    if (!query.trim()) return { locations: [], publicLocations: [] };
    const data = unwrap(await api.get(`/locations/search?q=${encodeURIComponent(query)}`));
    return {
      locations: data.locations ?? [],
      publicLocations: data.public_locations ?? [],
    };
  },
  directory: (filters) => api.get(`/locations?${queryString(filters)}`).then(unwrap),
  detail: (id) => api.get(`/locations/${id}`).then(unwrap),
  reviews: (id, filters) => api.get(`/locations/${id}/reviews?${queryString(filters)}`).then(unwrap),
  myReview: (id) => api.get(`/locations/${id}/my-review`).then(unwrap),
  mine: () => api.get('/locations/mine').then(unwrap),
  suggestionContext: (id) => api.get(`/locations/${id}/suggestion`).then(unwrap),
  submissionPhoto: (id) => api.blob(`/locations/submissions/${id}/photo`),
  submit: ({ locationId, locationSource = 'osm', lat, lng, address = '', proposedName, description, photo, removePhoto }) => {
    const form = new FormData();
    if (locationId !== null && locationId !== undefined) form.set('location_id', String(locationId));
    form.set('location_source', locationSource);
    if (locationSource === 'manual') {
      form.set('lat', String(lat));
      form.set('lng', String(lng));
      form.set('address', address);
    }
    form.set('proposed_name', proposedName);
    form.set('description', description);
    if (photo) form.set('photo', photo);
    if (removePhoto) form.set('remove_photo', '1');
    return api.upload('/locations/suggestions', form).then(unwrap);
  },
  saveReview: (id, { rating, comment, photo, removePhoto }) => {
    const form = new FormData();
    form.set('rating', String(rating));
    form.set('comment', comment);
    if (photo) form.set('photo', photo);
    if (removePhoto) form.set('remove_photo', '1');
    return api.upload(`/locations/${id}/review`, form).then(unwrap);
  },
  reportReview: (id, reason, description) => api.post(`/location-reviews/${id}/report`, { reason, description }).then(unwrap),
};
