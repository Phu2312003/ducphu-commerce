import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, api } from './api'
import { USER_AUTH_TOKEN_KEY } from './authKeys'

function jsonResponse(body: unknown, init: ResponseInit = {}) {
  return new Response(JSON.stringify(body), {
    headers: { 'Content-Type': 'application/json' },
    ...init,
  })
}

describe('api client', () => {
  beforeEach(() => {
    window.localStorage.clear()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('serializes JSON and attaches the stored bearer token', async () => {
    window.localStorage.setItem(USER_AUTH_TOKEN_KEY, JSON.stringify('test-token'))
    const fetchMock = vi.fn().mockResolvedValue(
      jsonResponse({
        success: true,
        message: 'ok',
        data: { id: '42' },
      })
    )
    vi.stubGlobal('fetch', fetchMock)

    await expect(api.post<{ id: string }>('/items', { name: 'Bàn phím' })).resolves.toEqual({
      id: '42',
    })

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit]
    const headers = new Headers(init.headers)
    expect(url).toBe('/api/v1/items')
    expect(init.method).toBe('POST')
    expect(init.body).toBe(JSON.stringify({ name: 'Bàn phím' }))
    expect(headers.get('Content-Type')).toBe('application/json')
    expect(headers.get('Authorization')).toBe('Bearer test-token')
  })

  it('keeps native request bodies unchanged', async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValue(jsonResponse({ success: true, message: 'ok', data: { accepted: true } }))
    vi.stubGlobal('fetch', fetchMock)
    const body = new URLSearchParams({ query: 'laptop' })

    await api.post('/search', body)

    const [, init] = fetchMock.mock.calls[0] as [string, RequestInit]
    const headers = new Headers(init.headers)
    expect(init.body).toBe(body)
    expect(headers.has('Content-Type')).toBe(false)
  })

  it('preserves structured API errors', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      jsonResponse(
        {
          success: false,
          message: 'Dữ liệu không hợp lệ',
          errors: { email: ['Email đã tồn tại'] },
        },
        { status: 422 }
      )
    )
    vi.stubGlobal('fetch', fetchMock)

    await expect(api.post('/users', { email: 'used@example.com' })).rejects.toMatchObject({
      name: 'ApiError',
      message: 'Dữ liệu không hợp lệ',
      status: 422,
      errors: { email: ['Email đã tồn tại'] },
    })
  })

  it('turns an HTML server failure into a safe ApiError', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response('<html>private server detail</html>', {
          status: 500,
          statusText: 'Internal Server Error',
          headers: { 'Content-Type': 'text/html' },
        })
      )
    )

    await expect(api.get('/broken')).rejects.toEqual(
      expect.objectContaining<ApiError>({
        name: 'ApiError',
        message: 'Internal Server Error',
        status: 500,
      })
    )
  })

  it('aborts requests that exceed their timeout', async () => {
    vi.useFakeTimers()
    vi.stubGlobal(
      'fetch',
      vi.fn((_url: string, init: RequestInit) => {
        return new Promise<Response>((_resolve, reject) => {
          init.signal?.addEventListener('abort', () => {
            reject(new DOMException('Aborted', 'AbortError'))
          })
        })
      })
    )

    const request = api.get('/slow', { timeoutMs: 50 })
    const assertion = expect(request).rejects.toMatchObject({
      name: 'ApiError',
      status: 408,
    })

    await vi.advanceTimersByTimeAsync(50)
    await assertion
  })
})
