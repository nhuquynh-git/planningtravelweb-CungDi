import test from 'node:test';
import assert from 'node:assert/strict';
import {
  getExpenseShareDisplayStatus,
  hasExpenseTotalMismatch,
} from './expenseUtils.js';

test('giữ nguyên trạng thái thật từ backend (không ép unpaid/paid 0đ sang Miễn phí)', () => {
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: 0 }), 'unpaid');
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: null }), 'unpaid');
  assert.equal(getExpenseShareDisplayStatus({ status: 'paid', amount_owed: 0 }), 'paid');
  assert.equal(getExpenseShareDisplayStatus({ status: 'waived', amount_owed: 0 }), 'waived');
  assert.equal(getExpenseShareDisplayStatus({ status: 'covers_other', amount_owed: 100000 }), 'covers_other');
  assert.equal(getExpenseShareDisplayStatus({ status: 'advanced', amount_owed: 100000 }), 'advanced');
});

test('giữ nguyên trạng thái Được bao và không ghi đè khi actual_cost bằng 0', () => {
  assert.equal(getExpenseShareDisplayStatus({
    status: 'covered',
    amount_owed: 100000,
    covered_by_share_id: 12,
  }), 'covered');
  assert.equal(getExpenseShareDisplayStatus(
    { status: 'unpaid', amount_owed: null },
    { actual_cost: 0 },
  ), 'unpaid');
});

test('nhận diện tổng ô khác tổng thực tế', () => {
  assert.equal(hasExpenseTotalMismatch({ actual_cost: 200000, total_owed: 250000 }), true);
  assert.equal(hasExpenseTotalMismatch({ actual_cost: 200000, total_owed: 200000 }), false);
  assert.equal(hasExpenseTotalMismatch({ actual_cost: null, total_owed: 200000 }), false);
});
