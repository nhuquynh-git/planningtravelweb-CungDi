import test from 'node:test';
import assert from 'node:assert/strict';
import { getPlanDurationDays } from './homeUtils.js';

test('derives inclusive trip days from dates when duration is not stored', () => {
  assert.equal(getPlanDurationDays({ start_date: '2026-12-01', end_date: '2026-12-02' }), 2);
  assert.equal(getPlanDurationDays({ duration_days: 4 }), 4);
  assert.equal(getPlanDurationDays({ start_date: '2026-12-02', end_date: '2026-12-01' }), null);
});
