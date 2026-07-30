export function getErrorMessage(error: unknown, fallback = 'Đã có lỗi xảy ra.') {
  if (error instanceof Error) {
    return error.message
  }

  return fallback
}
