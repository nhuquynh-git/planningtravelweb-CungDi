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

  /**
   * Tạo đơn chờ chuyển khoản (không cộng lượt).
   * Trả về đơn kèm hướng dẫn VietQR; đơn đang chờ còn hạn thì trả lại chính đơn đó.
   */
  createOrder: (pkg, paymentMethod = 'bank') => unwrap(api.post('/credits/purchase', {
    package: pkg,
    payment_method: paymentMethod,
  })),

  order: (orderId) => unwrap(api.get(`/credits/orders/${orderId}`)),

  cancelOrder: (orderId) => unwrap(api.post(`/credits/orders/${orderId}/cancel`, {})),

  /** Khách báo đã chuyển khoản; backend chỉ ghi nhận, không cộng lượt. */
  claimTransfer: (orderId) => unwrap(api.post(`/credits/orders/${orderId}/claim`, {})),

  activeOrder: () => unwrap(api.get('/credits/orders/active')),
  orderHistory: (page = 1, perPage = 20) => unwrap(api.get(`/credits/orders?page=${page}&per_page=${perPage}`)),
  reportIssue: (orderId, description = '') => unwrap(api.post(`/credits/orders/${orderId}/report`, { description })),
  messages: (orderId) => unwrap(api.get(`/credits/orders/${orderId}/messages`)),
  sendMessage: (orderId, message) => unwrap(api.post(`/credits/orders/${orderId}/messages`, { message })),

  history: (page = 1, perPage = 20) => unwrap(api.get(`/credits/history?page=${page}&per_page=${perPage}`)),

  adminOrders: (params = {}) => {
    const query = new URLSearchParams(
      Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined),
    ).toString();
    return unwrap(api.get(`/admin/credit-orders${query ? `?${query}` : ''}`));
  },
  adminOrder: (orderId) => unwrap(api.get(`/admin/credit-orders/${orderId}`)),
  approveReview: (orderId, receivedAmount, note = '') => unwrap(api.post(`/admin/credit-orders/${orderId}/approve-review`, {
    received_amount: receivedAmount,
    note,
  })),
  rejectReview: (orderId, note = '') => unwrap(api.post(`/admin/credit-orders/${orderId}/reject-review`, { note })),
  grantAdminSelf: (packageName, note = '') => unwrap(api.post('/admin/credits/grant-self', {
    package: packageName,
    note,
  })),
  grantUserCredits: (userId, packageName, note = '') => unwrap(api.post(`/admin/users/${userId}/credits`, {
    package: packageName,
    note,
  })),
  adminMessages: (orderId) => unwrap(api.get(`/admin/credit-orders/${orderId}/messages`)),
  sendAdminMessage: (orderId, message) => unwrap(api.post(`/admin/credit-orders/${orderId}/messages`, { message })),
};
