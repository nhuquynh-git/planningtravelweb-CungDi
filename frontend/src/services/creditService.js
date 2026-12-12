import { api } from './api';

/** Lấy data từ envelope status/message/data của backend hiện tại. */
const unwrap = async (request) => {
  const response = await request;
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu thất bại');
  return response.data;
};

export const creditService = {
  packages: () => unwrap(api.get('/credits/packages')),
  balance: () => unwrap(api.get('/credits/balance')),
  history: (page = 1, perPage = 20) => unwrap(api.get(`/credits/history?page=${page}&per_page=${perPage}`)),
  purchase: (pkg, paymentMethod) => unwrap(api.post('/credits/purchase', {
    package: pkg,
    payment_method: paymentMethod,
  })),

  order: (orderId) => unwrap(api.get(`/credits/orders/${orderId}`)),

  cancelOrder: (orderId) => unwrap(api.post(`/credits/orders/${orderId}/cancel`, {})),

  history: (page = 1, perPage = 10) => unwrap(api.get(`/credits/history?page=${page}&per_page=${perPage}`)),
};
