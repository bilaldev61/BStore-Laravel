import assert from 'node:assert/strict'
import test from 'node:test'
import { loadModule } from './load-module.mjs'

const { formatPrice } = await loadModule('../src/lib/format.ts')

test('a whole-dollar price drops the trailing .00', () => {
  assert.equal(formatPrice(1299), '$1,299')
  assert.equal(formatPrice(199), '$199')
  assert.equal(formatPrice(0), '$0')
})

test('a price with cents still shows both digits', () => {
  assert.equal(formatPrice(19.99), '$19.99')
  // Not "$19.5": a single decimal place reads like a rounding mistake.
  assert.equal(formatPrice(19.5), '$19.50')
})

test('a missing price stays missing instead of rendering as zero', () => {
  assert.equal(formatPrice(null), null)
  assert.equal(formatPrice(undefined), null)
})
