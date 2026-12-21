import assert from 'node:assert/strict';
import test from 'node:test';
import {
  PLAN_CREATE_DRAFT_TTL_MS,
  clearPlanCreateDraft,
  extractPlanFieldErrors,
  isNoCreditsError,
  loadPlanCreateDraft,
  sanitizeReturnTo,
  savePlanCreateDraft,
  validatePlanCreateForm,
} from './planCreateDraft.js';

function createMemoryStorage() {
  const map = new Map();
  return {
    getItem: (key) => (map.has(key) ? map.get(key) : null),
    setItem: (key, value) => { map.set(key, String(value)); },
    removeItem: (key) => { map.delete(key); },
  };
}

test('sanitizeReturnTo chỉ nhận đường dẫn nội bộ hợp lệ và chặn open redirect', () => {
  assert.equal(sanitizeReturnTo('/plans/new'), '/plans/new');
  assert.equal(sanitizeReturnTo(' /plans/new?tab=1 '), '/plans/new?tab=1');
  assert.equal(sanitizeReturnTo('https://evil.example/plans/new'), '');
  assert.equal(sanitizeReturnTo('//evil.example/plans/new'), '');
  assert.equal(sanitizeReturnTo('/\\evil.example'), '');
  assert.equal(sanitizeReturnTo('javascript:alert(1)'), '');
  assert.equal(sanitizeReturnTo(null), '');
});

test('validatePlanCreateForm báo lỗi từng trường khi thiếu thông tin bắt buộc hoặc ngày sai', () => {
  const missing = validatePlanCreateForm({
    title: '   ',
    destination: '',
    start_date: '2026-12-25',
    end_date: '2026-12-20',
  });
  assert.ok(missing.title);
  assert.ok(missing.destination);
  assert.ok(missing.end_date);

  const badDate = validatePlanCreateForm({
    title: 'Chuyến đi Đà Lạt',
    destination: 'Đà Lạt',
    start_date: '2026-02-31',
    end_date: '',
  });
  assert.ok(badDate.start_date);
  assert.equal(badDate.title, undefined);

  const valid = validatePlanCreateForm({
    title: 'Chuyến đi Đà Lạt',
    destination: 'Đà Lạt',
    destination_city_id: '1',
    destination_city_ids: ['1', '2'],
    start_date: '',
    end_date: '',
  });
  assert.deepEqual(valid, {});
});

test('lưu và khôi phục nháp form tạo plan theo userId, kèm cờ hadPhoto và hết hạn TTL', () => {
  const storage = createMemoryStorage();
  const baseTime = 1_700_000_000_000;
  const inputForm = {
    title: 'Khám phá Tây Bắc',
    destination: 'Hà Giang',
    destination_city_id: '1',
    destination_city_ids: ['1', '2'],
    type: 'adventure',
    start_date: '2026-12-20',
    end_date: '2026-12-23',
    description: 'Lịch trình nhóm 4 người',
    visibility: 'public',
    plan_tier: 'premium',
  };

  assert.equal(
    savePlanCreateDraft(42, inputForm, {
      hadPhoto: true,
      idempotencyKey: 'idem_draft_123456',
      now: baseTime,
      storage,
    }),
    true,
  );

  // Tài khoản khác không đọc được nháp của user 42.
  assert.equal(loadPlanCreateDraft(99, { now: baseTime + 1000, storage }), null);

  // Đúng userId khôi phục đầy đủ dữ liệu form + cờ hadPhoto + idempotencyKey.
  const restored = loadPlanCreateDraft(42, { now: baseTime + 5000, storage });
  assert.deepEqual(restored, {
    form: inputForm,
    hadPhoto: true,
    idempotencyKey: 'idem_draft_123456',
  });

  // Quá hạn TTL -> tự dọn và trả null.
  assert.equal(
    loadPlanCreateDraft(42, { now: baseTime + PLAN_CREATE_DRAFT_TTL_MS + 1, storage }),
    null,
  );

  // Xóa nháp thủ công khi tạo thành công hoặc bấm Hủy.
  savePlanCreateDraft(42, inputForm, { now: baseTime, storage });
  clearPlanCreateDraft({ storage });
  assert.equal(loadPlanCreateDraft(42, { now: baseTime + 100, storage }), null);
});

test('nhận diện lỗi NO_CREDITS và trích xuất field errors từ lỗi API', () => {
  const noCreditsErr = Object.assign(new Error('Hết lượt'), {
    status: 409,
    code: 'NO_CREDITS',
    errors: { code: 'NO_CREDITS' },
  });
  assert.equal(isNoCreditsError(noCreditsErr), true);
  assert.deepEqual(extractPlanFieldErrors(noCreditsErr), {});

  const fieldErr = Object.assign(new Error('Dữ liệu không hợp lệ'), {
    status: 422,
    errors: {
      title: 'Vui lòng nhập tên plan.',
      destination: 'Vui lòng nhập điểm đến.',
      code: 'IGNORED_META',
    },
  });
  assert.equal(isNoCreditsError(fieldErr), false);
  assert.deepEqual(extractPlanFieldErrors(fieldErr), {
    title: 'Vui lòng nhập tên plan.',
    destination: 'Vui lòng nhập điểm đến.',
  });
});
