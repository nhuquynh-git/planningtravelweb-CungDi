import test from 'node:test';
import assert from 'node:assert/strict';
import { getExpenseShareDisplayStatus } from './expenseUtils.js';

test('hiển thị Miễn phí khi ô chi phí thực tế nhập 0', () => {
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: 0 }), 'waived');
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: '0' }), 'waived');
});

test('không đổi trạng thái khi ô chưa nhập hoặc đã là Miễn phí', () => {
  assert.equal(getExpenseShareDisplayStatus({ status: 'unpaid', amount_owed: null }), 'unpaid');
  assert.equal(getExpenseShareDisplayStatus({ status: 'waived', amount_owed: 0 }), 'waived');
});
