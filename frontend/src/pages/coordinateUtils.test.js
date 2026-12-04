import test from 'node:test';
import assert from 'node:assert/strict';
import { parseCoordinatePair } from './coordinateUtils.js';

test('parses Google Maps decimal latitude and longitude', () => {
  assert.deepEqual(parseCoordinatePair(' 10.762622, 106.660172 '), { lat: 10.762622, lng: 106.660172 });
});

test('accepts valid coordinate boundaries and rejects out-of-range values', () => {
  assert.deepEqual(parseCoordinatePair('-90, 180'), { lat: -90, lng: 180 });
  assert.equal(parseCoordinatePair('-90.1, 0'), null);
  assert.equal(parseCoordinatePair('0, 180.1'), null);
});

test('rejects coordinate formats that cannot be safely interpreted', () => {
  assert.equal(parseCoordinatePair('106.66, 10.76'), null);
  assert.equal(parseCoordinatePair('10°45\'45.4"N 106°39\'36.6"E'), null);
  assert.equal(parseCoordinatePair('not coordinates'), null);
});
