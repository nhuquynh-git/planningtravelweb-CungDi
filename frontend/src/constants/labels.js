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

// Cụm từ ghép sau "… phút đi …" (VD: "5 phút đi xe máy").
export const TRAVEL_MODE_PHRASES = {
  motorbike: 'xe máy',
  car: 'ô tô',
  walking: 'bộ',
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

// Trạng thái ô chi phí thực tế (SPEC §3) — tách nhãn & thứ tự chú giải khỏi component.
export const EXPENSE_SHARE_STATUS_LABELS = {
  unpaid: 'Chưa đóng',
  paid: 'Đã đóng',
  covers_other: 'Bao',
  covered: 'Được bao',
  advanced: 'Ứng trước',
  short: 'Thiếu',
  waived: 'Miễn phí',
};

export const EXPENSE_SHARE_LEGEND_ORDER = [
  'covers_other',
  'advanced',
  'paid',
  'short',
  'waived',
  'covered',
  'unpaid',
];

// Thông báo: nhãn hiển thị + icon + tông màu badge (không hard-code trong component).
export const NOTIFICATION_TYPE_LABELS = {
  plan_like: 'Lượt thích',
  plan_comment: 'Bình luận',
  comment_reply: 'Trả lời',
  join_request: 'Yêu cầu tham gia',
  join_accepted: 'Đã chấp nhận',
  join_rejected: 'Bị từ chối',
  member_removed: 'Bị xóa khỏi plan',
  member_left: 'Thành viên rời plan',
  plan_upgraded: 'Nâng cấp Premium',
  plan_deleted: 'Plan đã xóa',
  cost_updated: 'Chi phí',
  saved_plan_unavailable: 'Plan đã lưu',
  credit_refunded: 'Hoàn lượt',
  credit_purchased: 'Mua lượt',
  plan_hidden: 'Bị ẩn khỏi plan',
  plan_updated: 'Cập nhật',
  premium_expiring: 'Premium',
  location_submission_pending: 'Đề xuất địa điểm mới',
  location_submission_approved: 'Địa điểm đã được duyệt',
  location_submission_rejected: 'Đề xuất địa điểm bị từ chối',
  location_review_pending: 'Đánh giá có ảnh chờ duyệt',
  location_review_approved: 'Đánh giá đã được duyệt',
  location_review_rejected: 'Đánh giá có ảnh bị từ chối',
};

export const NOTIFICATION_TYPE_ICONS = {
  plan_like: 'heart',
  plan_comment: 'comment',
  comment_reply: 'comment',
  join_request: 'users',
  join_accepted: 'check',
  join_rejected: 'close',
  member_removed: 'trash',
  member_left: 'logout',
  plan_upgraded: 'premium',
  plan_deleted: 'trash',
  cost_updated: 'wallet',
  saved_plan_unavailable: 'bookmark',
  credit_refunded: 'premium',
  credit_purchased: 'premium',
  plan_hidden: 'eye',
  plan_updated: 'edit',
  premium_expiring: 'premium',
  location_submission_pending: 'pin',
  location_submission_approved: 'check',
  location_submission_rejected: 'close',
  location_review_pending: 'image',
  location_review_approved: 'check',
  location_review_rejected: 'close',
};

export const NOTIFICATION_TYPE_TONES = {
  plan_like: 'rose',
  plan_comment: 'blue',
  comment_reply: 'blue',
  join_request: 'amber',
  join_accepted: 'green',
  join_rejected: 'rose',
  member_removed: 'rose',
  member_left: 'violet',
  plan_upgraded: 'gold',
  plan_deleted: 'rose',
  cost_updated: 'green',
  saved_plan_unavailable: 'blue',
  credit_refunded: 'green',
  credit_purchased: 'green',
  plan_hidden: 'rose',
  plan_updated: 'teal',
  premium_expiring: 'gold',
  location_submission_pending: 'amber',
  location_submission_approved: 'green',
  location_submission_rejected: 'rose',
  location_review_pending: 'amber',
  location_review_approved: 'green',
  location_review_rejected: 'rose',
};

export const NOTIFICATION_CATEGORY_LABELS = {
  interaction: 'Tương tác',
  member: 'Thành viên',
  cost: 'Chi phí',
  system: 'Hệ thống',
};

export const PAYMENT_METHOD_LABELS = {
  momo: 'MoMo',
  bank: 'Chuyển khoản ngân hàng',
  zalopay: 'ZaloPay',
};

export const CREDIT_PACKAGE_LABELS = {
  credits_1: 'Gói 1 lượt',
  credits_10: 'Gói 10 lượt',
  credits_20: 'Gói 20 lượt',
};

export const CREDIT_ORDER_STATUS_LABELS = {
  pending: 'Chờ thanh toán',
  pending_review: 'Chờ duyệt',
  success: 'Đã thanh toán',
  failed: 'Hủy',
  expired: 'Hết hạn thanh toán',
  refunded: 'Đã hoàn tiền',
};

export const CREDIT_LEDGER_TYPE_LABELS = {
  purchase: 'Mua lượt',
  consume_create: 'Tạo plan Premium',
  consume_upgrade: 'Nâng cấp Premium',
  refund: 'Hoàn lượt',
  adjust: 'Điều chỉnh',
};

export const formatVnd = (value) => {
  const number = Number(value ?? 0);
  return `${number.toLocaleString('vi-VN')}đ`;
};

/** DB lưu UTC: hiển thị theo giờ máy người dùng. */
export const formatDateTime = (value) => {
  if (!value) return '—';
  const iso = String(value).includes('T') ? value : `${String(value).replace(' ', 'T')}Z`;
  const date = new Date(iso);
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('vi-VN');
};
