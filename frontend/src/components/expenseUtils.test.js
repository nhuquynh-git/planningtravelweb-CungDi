import test from 'node:test';
import assert from 'node:assert/strict';
import {
  getExpenseShareDisplayStatus,
  hasExpenseTotalMismatch,
} from './expenseUtils.js';

test('hiển thị Miễn phí khi ô chi phí thực tế nhập 0', () => {
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: 0 }), 'waived');
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: '0' }), 'waived');
});
test('không đổi trạng thái khi ô chưa nhập hoặc đã là Miễn phí', () => {
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: null }), 'unpaid');
  assert.equal(getExpenseShareDisplayStatus({ status: 'waived', amount_owed: 0 }), 'waived');
});

test('giữ tag Được bao khi ô được bao có số tiền 0', () => {
  assert.equal(getExpenseShareDisplayStatus({
    status: 'covered',
    amount_owed: 0,
    covered_by_share_id: 12,
  }), 'covered');
});

test('địa điểm thực tế 0 luôn hiển thị Miễn phí', () => {
  assert.equal(getExpenseShareDisplayStatus(
    { status: 'unpaid', amount_owed: null },
    { actual_cost: 0 },
  ), 'waived');
});

test('nhận diện tổng ô khác tổng thực tế', () => {
  assert.equal(hasExpenseTotalMismatch({ actual_cost: 200000, total_owed: 250000 }), true);
  assert.equal(hasExpenseTotalMismatch({ actual_cost: 200000, total_owed: 200000 }), false);
  assert.equal(hasExpenseTotalMismatch({ actual_cost: null, total_owed: 200000 }), false);
});
