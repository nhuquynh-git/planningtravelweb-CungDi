import test from 'node:test';
import assert from 'node:assert/strict';
import { paginationItems } from './pagination.js';

test('paginationItems keeps five pages on either side of the current page', () => {
  assert.deepEqual(paginationItems(10, 20, 5), [1, '...', 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, '...', 20]);
});

test('paginationItems shows all pages for a short list', () => {
  assert.deepEqual(paginationItems(5, 6, 5), [1, 2, 3, 4, 5, 6]);
});
