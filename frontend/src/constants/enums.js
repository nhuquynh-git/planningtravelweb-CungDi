// Enum theo docs/SPEC.md §3. Không tự thêm giá trị mới.
export const PLAN_TYPES = ['nghi_duong', 'sinh_thai', 'culture', 'giai_tri', 'adventure', 'sport', 'mice', 'food_shopping'];
export const VISIBILITIES = ['private', 'public'];
export const CATEGORIES = ['di_chuyen', 'noi_o', 'an_uong', 'ca_phe', 'vui_choi', 'mua_sam'];
export const TRAVEL_MODES = ['motorbike', 'car', 'walking'];
export const MEMBER_ROLES = ['truong_nhom', 'thanh_vien'];
export const PLAN_MEMBER_STATUSES = ['pending', 'active', 'left', 'removed', 'rejected', 'cancelled'];
export const LOCATION_REVIEW_STATUSES = ['visible', 'hidden', 'deleted', 'pending', 'rejected'];
export const PLAN_TIERS = ['standard', 'premium'];
export const EXPENSE_SHARE_STATUSES = [
  'unpaid', 'paid', 'covers_other', 'covered', 'advanced', 'short', 'waived',
];
export const CREDIT_PACKAGES = ['credits_1', 'credits_10', 'credits_20'];
export const PAYMENT_METHODS = ['momo', 'bank', 'zalopay'];
// Loại biến động trong credit_ledger (SPEC §3), dùng cho bộ lọc lịch sử lượt.
export const CREDIT_LEDGER_TYPES = ['purchase', 'consume_create', 'consume_upgrade', 'refund', 'adjust'];

// Thông báo: enum loại/nhóm/hành động theo backend NotificationService.
export const NOTIFICATION_CATEGORIES = ['interaction', 'member', 'cost', 'system'];
export const NOTIFICATION_TYPES = [
  'plan_like', 'plan_comment', 'comment_reply', 'join_request', 'join_accepted',
  'join_rejected', 'member_removed', 'member_left', 'cost_updated',
  'saved_plan_unavailable', 'plan_upgraded', 'plan_deleted', 'credit_refunded',
  'plan_updated', 'plan_hidden', 'credit_purchased', 'location_submission_pending',
  'location_submission_approved', 'location_submission_rejected', 'location_review_pending',
  'location_review_approved', 'location_review_rejected',
];
export const NOTIFICATION_ACTIONS = ['join_request', 'open_plan', 'view_cost', 'unsave', 'open_premium', 'open_moderation'];
