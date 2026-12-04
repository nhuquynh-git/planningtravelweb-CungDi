import { api } from './api';

/** Lấy data từ envelope status/message/data của backend hiện tại. */
const unwrap = async (request) => {
  const response = await request;
  if (response.status !== 'success') throw new Error(response.message || 'Yêu cầu thất bại');
  return response.data;
};

export const creditService = {
  packages: () => unwrap(api.get('/credits/packages')),
  purchase: (pkg, paymentMethod) => unwrap(api.post('/credits/purchase', {
    package: pkg,
    payment_method: paymentMethod,
  })),
};
