import { api } from './api';

function unwrap(response) {
  if (response.status !== 'success') {
    throw new Error(response.message || 'Yêu cầu thành tựu thất bại');
  }
  return response.data;
}

export const achievementService = {
  summary: () => api.get('/achievements').then(unwrap),
  redeem: () => api.post('/achievements/redeem', {}).then(unwrap),
};
