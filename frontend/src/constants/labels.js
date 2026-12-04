// Nhãn tiếng Việt tách riêng khỏi enum (AGENTS.md §5).
export const PLAN_TYPE_LABELS = {
  nghi_duong: 'Nghỉ dưỡng',
  sinh_thai: 'Sinh thái',
  culture: 'Văn hóa, lịch sử',
  giai_tri: 'Giải trí',
  adventure: 'Khám phá, mạo hiểm',
  sport: 'Thể thao',
  mice: 'MICE',
  food_shopping: 'Ẩm thực, mua sắm',
  resort: 'Nghỉ dưỡng',
  eco: 'Sinh thái',
  kham_pha: 'Khám phá, mạo hiểm',
  mao_hiem: 'Mạo hiểm',
  entertainment: 'Giải trí',
};

export const VISIBILITY_LABELS = {
  private: 'Riêng tư',
  public: 'Công khai',
};

export const CATEGORY_LABELS = {
  di_chuyen: 'Di chuyển',
  noi_o: 'Nơi ở',
  an_uong: 'Ăn uống',
  ca_phe: 'Cà phê',
  vui_choi: 'Vui chơi',
  mua_sam: 'Mua sắm',
};

export const TRAVEL_MODE_LABELS = {
  motorbike: 'Xe máy',
  car: 'Ô tô',
  walking: 'Đi bộ',
};

export const MEMBER_ROLE_LABELS = {
  truong_nhom: 'Trưởng nhóm',
  thanh_vien: 'Thành viên',
};

export const PLAN_MEMBER_STATUS_LABELS = {
  pending: 'Chờ duyệt',
  active: 'Đang tham gia',
  left: 'Đã rời plan',
  removed: 'Đã bị xóa',
  rejected: 'Đã từ chối',
  cancelled: 'Đã hủy yêu cầu',
};

export const PLAN_TIER_LABELS = {
  standard: 'Standard',
  premium: 'Premium',
};

export const PAYMENT_METHOD_LABELS = {
  momo: 'MoMo',
  bank: 'Chuyển khoản ngân hàng',
  zalopay: 'ZaloPay',
};

export const formatVnd = (value) => {
  const number = Number(value ?? 0);
  return `${number.toLocaleString('vi-VN')}đ`;
};
