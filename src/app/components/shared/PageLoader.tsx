export function PageLoader({ message = 'Đang tải dữ liệu...' }: { message?: string }) {
  return (
    <div className="flex items-center justify-center py-16">
      <div className="text-center">
        <div className="mx-auto mb-4 h-12 w-12 animate-spin rounded-full border-b-2 border-blue-600" />
        <p className="text-sm text-gray-600">{message}</p>
      </div>
    </div>
  )
}
