import { PLAN_TIERS, PLAN_TYPES, VISIBILITIES } from '../constants/enums.js';

export const PLAN_CREATE_DRAFT_KEY = 'cungdi_plan_create_draft_v1';
export const PLAN_CREATE_DRAFT_TTL_MS = 30 * 60 * 1000;

export const EMPTY_PLAN_FORM = {
  title: '',
  destination: '',
  destination_city_id: '',
  destination_city_ids: [],
  type: 'nghi_duong',
  start_date: '',
  end_date: '',
  description: '',
  visibility: 'private',
  plan_tier: 'standard',
};

const FORM_FIELDS = ['title', 'destination', 'destination_city_id', 'destination_city_ids', 'type', 'start_date', 'end_date', 'description', 'visibility', 'plan_tier'];

function getDefaultStorage() {
  try {
    return typeof sessionStorage !== 'undefined' ? sessionStorage : null;
  } catch {
    return null;
  }
}

/** Chỉ chấp nhận đường dẫn nội bộ bắt đầu bằng "/" (tránh open redirect). */
export function sanitizeReturnTo(raw) {
  if (typeof raw !== 'string') return '';
  const trimmed = raw.trim();
  if (!trimmed.startsWith('/') || trimmed.startsWith('//') || trimmed.includes('\\')) {
    return '';
  }
  return trimmed;
}

/** Kiểm tra chuỗi ngày YYYY-MM-DD có phải ngày lịch hợp lệ không. */
function isValidIsoDate(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [y, m, d] = value.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  return dt.getUTCFullYear() === y && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d;
}

/** Validate dữ liệu form tạo plan, trả map lỗi từng trường (AC-QP-06). */
export function validatePlanCreateForm(form) {
  const errors = {};
  const title = (form?.title ?? '').trim();
  const destination = (form?.destination ?? '').trim();
  const startDate = (form?.start_date ?? '').trim();
  const endDate = (form?.end_date ?? '').trim();

  if (!title) {
    errors.title = 'Vui lòng nhập tên plan.';
  } else if (title.length > 255) {
    errors.title = 'Tên plan tối đa 255 ký tự.';
  }

  const destinationIds = Array.isArray(form?.destination_city_ids)
    ? form.destination_city_ids
    : (form?.destination_city_id ? [form.destination_city_id] : []);
  if (!destination || destinationIds.length === 0) {
    errors.destination = 'Vui lòng chọn ít nhất một điểm đến.';
  } else if (destination.length > 255) {
    errors.destination = 'Điểm đến tối đa 255 ký tự.';
  }

  const startOk = !startDate || isValidIsoDate(startDate);
  const endOk = !endDate || isValidIsoDate(endDate);
  if (!startOk) {
    errors.start_date = 'Ngày bắt đầu không hợp lệ.';
  }
  if (!endOk) {
    errors.end_date = 'Ngày kết thúc không hợp lệ.';
  }
  if (startDate && endDate && startOk && endOk && endDate < startDate) {
    errors.end_date = 'Ngày kết thúc phải từ ngày bắt đầu trở đi.';
  }

  return errors;
}

/** Lọc các lỗi theo trường trả từ backend (bỏ qua metadata code). */
export function extractPlanFieldErrors(err) {
  const raw = err?.errors;
  if (!raw || typeof raw !== 'object') return {};
  const out = {};
  for (const field of FORM_FIELDS) {
    if (typeof raw[field] === 'string' && raw[field].trim()) {
      out[field] = raw[field].trim();
    }
  }
  return out;
}

/** Nhận diện lỗi hết lượt Premium trả từ backend (HTTP 409 NO_CREDITS). */
export function isNoCreditsError(err) {
  return err?.code === 'NO_CREDITS' || err?.errors?.code === 'NO_CREDITS';
}

/** Lưu nháp form tạo plan theo userId khi người dùng bấm "Mua lượt". */
export function savePlanCreateDraft(
  userId,
  form,
  { hadPhoto = false, idempotencyKey = '', now = Date.now(), storage = getDefaultStorage() } = {},
) {
  if (!storage || !userId) return false;
  const safeForm = {
    title: String(form?.title ?? ''),
    destination: String(form?.destination ?? ''),
    destination_city_id: String(form?.destination_city_id ?? ''),
    destination_city_ids: Array.isArray(form?.destination_city_ids)
      ? form.destination_city_ids.map(String)
      : (form?.destination_city_id ? [String(form.destination_city_id)] : []),
    type: PLAN_TYPES.includes(form?.type) ? form.type : EMPTY_PLAN_FORM.type,
    start_date: String(form?.start_date ?? ''),
    end_date: String(form?.end_date ?? ''),
    description: String(form?.description ?? ''),
    visibility: VISIBILITIES.includes(form?.visibility) ? form.visibility : EMPTY_PLAN_FORM.visibility,
    plan_tier: PLAN_TIERS.includes(form?.plan_tier) ? form.plan_tier : EMPTY_PLAN_FORM.plan_tier,
  };
  try {
    storage.setItem(
      PLAN_CREATE_DRAFT_KEY,
      JSON.stringify({
        userId: String(userId),
        form: safeForm,
        hadPhoto: Boolean(hadPhoto),
        idempotencyKey: typeof idempotencyKey === 'string' ? idempotencyKey : '',
        savedAt: now,
      }),
    );
    return true;
  } catch {
    return false;
  }
}

/** Khôi phục nháp form tạo plan đúng theo userId hiện tại (không rò rỉ giữa tài khoản). */
export function loadPlanCreateDraft(
  userId,
  { now = Date.now(), storage = getDefaultStorage() } = {},
) {
  if (!storage || !userId) return null;
  try {
    const raw = storage.getItem(PLAN_CREATE_DRAFT_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    if (!parsed || typeof parsed !== 'object') {
      storage.removeItem(PLAN_CREATE_DRAFT_KEY);
      return null;
    }
    if (String(parsed.userId) !== String(userId)) {
      return null;
    }
    const savedAt = Number(parsed.savedAt);
    if (!Number.isFinite(savedAt) || now - savedAt > PLAN_CREATE_DRAFT_TTL_MS) {
      storage.removeItem(PLAN_CREATE_DRAFT_KEY);
      return null;
    }
    const savedForm = parsed.form ?? {};
    return {
      form: {
        title: String(savedForm.title ?? ''),
        destination: String(savedForm.destination ?? ''),
        destination_city_id: String(savedForm.destination_city_id ?? ''),
        destination_city_ids: Array.isArray(savedForm.destination_city_ids)
          ? savedForm.destination_city_ids.map(String)
          : (savedForm.destination_city_id ? [String(savedForm.destination_city_id)] : []),
        type: PLAN_TYPES.includes(savedForm.type) ? savedForm.type : EMPTY_PLAN_FORM.type,
        start_date: String(savedForm.start_date ?? ''),
        end_date: String(savedForm.end_date ?? ''),
        description: String(savedForm.description ?? ''),
        visibility: VISIBILITIES.includes(savedForm.visibility) ? savedForm.visibility : EMPTY_PLAN_FORM.visibility,
        plan_tier: PLAN_TIERS.includes(savedForm.plan_tier) ? savedForm.plan_tier : EMPTY_PLAN_FORM.plan_tier,
      },
      hadPhoto: Boolean(parsed.hadPhoto),
      idempotencyKey: typeof parsed.idempotencyKey === 'string' ? parsed.idempotencyKey : '',
    };
  } catch {
    storage.removeItem(PLAN_CREATE_DRAFT_KEY);
    return null;
  }
}

export function clearPlanCreateDraft({ storage = getDefaultStorage() } = {}) {
  if (!storage) return;
  try {
    storage.removeItem(PLAN_CREATE_DRAFT_KEY);
  } catch {
    // Bỏ qua nếu trình duyệt chặn storage.
  }
}
