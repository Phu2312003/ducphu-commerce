import { describe, expect, it } from 'vitest'
import { storage } from './storage'

describe('storage', () => {
  it('round-trips JSON values', () => {
    storage.set('preferences', { theme: 'dark', pageSize: 20 })

    expect(storage.get('preferences', null)).toEqual({ theme: 'dark', pageSize: 20 })
  })

  it('returns the fallback for malformed JSON', () => {
    window.localStorage.setItem('broken', '{not-json')

    expect(storage.get('broken', ['fallback'])).toEqual(['fallback'])
  })

  it('removes stored values', () => {
    storage.set('temporary', 'value')

    storage.remove('temporary')

    expect(storage.get('temporary', null)).toBeNull()
  })
})
