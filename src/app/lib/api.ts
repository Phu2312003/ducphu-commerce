import type { ApiResponse } from '../../types'
import { USER_AUTH_TOKEN_KEY } from './authKeys'
import { storage } from './storage'

const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')
const DEFAULT_TIMEOUT_MS = 15_000

export type RequestOptions = Omit<RequestInit, 'body'> & {
  body?: BodyInit | Record<string, unknown> | null
  token?: string | null
  tokenStorageKey?: string
  timeoutMs?: number
}

export class ApiError extends Error {
  status: number
  errors?: Record<string, string[]>

  constructor(message: string, status: number, errors?: Record<string, string[]>) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }
}

function isNativeBody(body: NonNullable<RequestOptions['body']>): body is BodyInit {
  return (
    typeof body === 'string' ||
    body instanceof FormData ||
    body instanceof URLSearchParams ||
    body instanceof Blob ||
    body instanceof ArrayBuffer ||
    ArrayBuffer.isView(body) ||
    (typeof ReadableStream !== 'undefined' && body instanceof ReadableStream)
  )
}

function isApiResponse<T>(value: unknown): value is ApiResponse<T> {
  return (
    typeof value === 'object' &&
    value !== null &&
    'success' in value &&
    typeof value.success === 'boolean'
  )
}

function responseMessage(value: unknown, fallback: string) {
  if (
    typeof value === 'object' &&
    value !== null &&
    'message' in value &&
    typeof value.message === 'string' &&
    value.message.trim()
  ) {
    return value.message
  }

  return fallback
}

async function parseResponse<T>(response: Response): Promise<T> {
  if (response.status === 204) {
    return {} as T
  }

  const responseText = await response.text()
  if (!responseText.trim()) {
    if (response.ok) return {} as T
    throw new ApiError(response.statusText || 'Request failed', response.status)
  }

  let payload: unknown
  try {
    payload = JSON.parse(responseText)
  } catch {
    const message = response.ok
      ? 'Máy chủ trả về dữ liệu không hợp lệ.'
      : response.statusText || 'Request failed'
    throw new ApiError(message, response.status)
  }

  if (!isApiResponse<T>(payload)) {
    throw new ApiError(
      responseMessage(
        payload,
        response.ok ? 'Máy chủ trả về dữ liệu không hợp lệ.' : 'Request failed'
      ),
      response.status
    )
  }

  if (!response.ok || !payload.success) {
    throw new ApiError(payload.message || 'Request failed', response.status, payload.errors)
  }

  return payload.data
}

async function request<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const {
    body,
    signal: callerSignal,
    timeoutMs = DEFAULT_TIMEOUT_MS,
    token: explicitToken,
    tokenStorageKey,
    ...fetchOptions
  } = options
  const token =
    explicitToken !== undefined
      ? explicitToken
      : storage.get<string | null>(tokenStorageKey || USER_AUTH_TOKEN_KEY, null)
  const headers = new Headers(fetchOptions.headers || {})
  const nativeBody = body != null && isNativeBody(body)

  if (!nativeBody && body != null && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }

  if (token && !headers.has('Authorization')) {
    headers.set('Authorization', `Bearer ${token}`)
  }

  const controller = new AbortController()
  let timedOut = false
  const abortFromCaller = () => controller.abort(callerSignal?.reason)

  if (callerSignal?.aborted) {
    abortFromCaller()
  } else {
    callerSignal?.addEventListener('abort', abortFromCaller, { once: true })
  }

  const timeoutId =
    timeoutMs > 0
      ? globalThis.setTimeout(() => {
          timedOut = true
          controller.abort()
        }, timeoutMs)
      : undefined

  try {
    const response = await fetch(`${API_BASE_URL}${path}`, {
      ...fetchOptions,
      headers,
      signal: controller.signal,
      body:
        nativeBody || body == null ? (body as BodyInit | null | undefined) : JSON.stringify(body),
    })

    return await parseResponse<T>(response)
  } catch (error) {
    if (timedOut) {
      throw new ApiError('Yêu cầu đã hết thời gian chờ. Vui lòng thử lại.', 408)
    }

    throw error
  } finally {
    if (timeoutId !== undefined) {
      globalThis.clearTimeout(timeoutId)
    }
    callerSignal?.removeEventListener('abort', abortFromCaller)
  }
}

export const api = {
  get: <T>(path: string, options?: RequestOptions) =>
    request<T>(path, { ...options, method: 'GET' }),
  post: <T>(path: string, body?: RequestOptions['body'], options?: RequestOptions) =>
    request<T>(path, { ...options, method: 'POST', body }),
  put: <T>(path: string, body?: RequestOptions['body'], options?: RequestOptions) =>
    request<T>(path, { ...options, method: 'PUT', body }),
  patch: <T>(path: string, body?: RequestOptions['body'], options?: RequestOptions) =>
    request<T>(path, { ...options, method: 'PATCH', body }),
  delete: <T>(path: string, options?: RequestOptions) =>
    request<T>(path, { ...options, method: 'DELETE' }),
}
