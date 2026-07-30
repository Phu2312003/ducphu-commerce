import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  Check,
  ChevronLeft,
  ChevronRight,
  Images,
  LoaderCircle,
  Search,
  Trash2,
  Upload,
  X,
} from 'lucide-react'
import { toast } from 'sonner'
import type { MediaAsset, MediaPagination, MediaUsage } from '../../../types'
import { adminService } from '../../services/admin'
import { getErrorMessage } from '../../utils/error'
import { SafeImage } from './SafeImage'

const ACCEPTED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
const ACCEPTED_IMAGE_INPUT = ACCEPTED_IMAGE_TYPES.join(',')
const MAX_LONG_EDGE = 2400
const MAX_SOURCE_BYTES = 20 * 1024 * 1024
const MAX_SOURCE_PIXELS = 50_000_000
const MAX_NORMALIZED_BYTES = 1_850_000

type PreviewAspect = 'square' | 'product' | 'landscape' | 'banner'

interface ImageUploaderProps {
  onUploaded: (url: string) => void
  onClear?: () => void
  label?: string
  usage?: MediaUsage
  value?: string | null
  selectedUrls?: string[]
  multiple?: boolean
  aspect?: PreviewAspect
  maxItems?: number
}

interface DecodedImage {
  source: CanvasImageSource
  width: number
  height: number
  dispose: () => void
}

const aspectClasses: Record<PreviewAspect, string> = {
  square: 'aspect-square max-w-48',
  product: 'aspect-square max-w-56',
  landscape: 'aspect-[16/10] max-w-md',
  banner: 'aspect-[16/7] max-w-xl',
}

function canvasToWebp(canvas: HTMLCanvasElement, quality: number): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (!blob || blob.type !== 'image/webp') {
          reject(
            new Error(
              'Trình duyệt này không thể tạo ảnh WEBP. Hãy dùng Chrome, Edge hoặc Firefox mới nhất.'
            )
          )
          return
        }
        resolve(blob)
      },
      'image/webp',
      quality
    )
  })
}

async function decodeImage(file: File): Promise<DecodedImage> {
  if (typeof createImageBitmap === 'function') {
    try {
      const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
      return {
        source: bitmap,
        width: bitmap.width,
        height: bitmap.height,
        dispose: () => bitmap.close(),
      }
    } catch {
      // Safari cũ có thể không hỗ trợ tùy chọn orientation; fallback sang HTMLImageElement.
    }
  }

  const objectUrl = URL.createObjectURL(file)
  const image = new window.Image()
  image.decoding = 'async'

  try {
    await new Promise<void>((resolve, reject) => {
      image.onload = () => resolve()
      image.onerror = () =>
        reject(
          new Error(
            'Không thể đọc ảnh. File có thể bị lỗi hoặc không đúng định dạng JPEG, PNG, WEBP.'
          )
        )
      image.src = objectUrl
    })

    return {
      source: image,
      width: image.naturalWidth,
      height: image.naturalHeight,
      dispose: () => URL.revokeObjectURL(objectUrl),
    }
  } catch (error) {
    URL.revokeObjectURL(objectUrl)
    throw error
  }
}

export async function prepareImageForUpload(file: File): Promise<File> {
  if (!ACCEPTED_IMAGE_TYPES.includes(file.type)) {
    throw new Error('Định dạng không được hỗ trợ. Vui lòng chọn ảnh JPEG, PNG hoặc WEBP.')
  }

  if (file.size <= 0 || file.size > MAX_SOURCE_BYTES) {
    throw new Error('Ảnh gốc phải nhỏ hơn 20 MB.')
  }

  const decoded = await decodeImage(file)

  try {
    if (
      decoded.width <= 0 ||
      decoded.height <= 0 ||
      decoded.width * decoded.height > MAX_SOURCE_PIXELS
    ) {
      throw new Error('Kích thước ảnh không hợp lệ hoặc vượt giới hạn xử lý an toàn 50 megapixel.')
    }

    const initialScale = Math.min(1, MAX_LONG_EDGE / Math.max(decoded.width, decoded.height))
    let width = Math.max(1, Math.round(decoded.width * initialScale))
    let height = Math.max(1, Math.round(decoded.height * initialScale))
    let quality = 0.84

    const canvas = document.createElement('canvas')

    for (let attempt = 0; attempt < 20; attempt += 1) {
      canvas.width = width
      canvas.height = height
      const context = canvas.getContext('2d')

      if (!context) {
        throw new Error('Trình duyệt không thể xử lý ảnh này.')
      }

      context.imageSmoothingEnabled = true
      context.imageSmoothingQuality = 'high'
      context.drawImage(decoded.source, 0, 0, width, height)

      const blob = await canvasToWebp(canvas, quality)
      if (blob.size <= MAX_NORMALIZED_BYTES) {
        const baseName = file.name.replace(/\.[^.]+$/, '').trim() || 'image'
        return new File([blob], `${baseName}.webp`, {
          type: 'image/webp',
          lastModified: Date.now(),
        })
      }

      if (quality > 0.52) {
        quality = Math.max(0.52, quality - 0.08)
        continue
      }

      const sizeScale = Math.min(0.86, Math.sqrt(MAX_NORMALIZED_BYTES / blob.size) * 0.94)
      const nextWidth = Math.max(1, Math.round(width * sizeScale))
      const nextHeight = Math.max(1, Math.round(height * sizeScale))
      if (Math.max(nextWidth, nextHeight) < 320) {
        throw new Error('Không thể tối ưu ảnh xuống dưới 1,8 MB mà vẫn giữ chất lượng an toàn.')
      }
      width = nextWidth
      height = nextHeight
      quality = 0.8
    }

    throw new Error('Không thể tối ưu ảnh xuống dưới 1,8 MB. Hãy chọn một ảnh khác.')
  } finally {
    decoded.dispose()
  }
}

interface MediaLibraryProps {
  isOpen: boolean
  onClose: () => void
  onSelect: (url: string) => void
  selectedUrls: string[]
  multiple: boolean
  maxItems?: number
}

function MediaLibrary({
  isOpen,
  onClose,
  onSelect,
  selectedUrls,
  multiple,
  maxItems,
}: MediaLibraryProps) {
  const [items, setItems] = useState<MediaAsset[]>([])
  const [pagination, setPagination] = useState<MediaPagination>({
    page: 1,
    per_page: 24,
    total: 0,
    last_page: 1,
  })
  const [draftQuery, setDraftQuery] = useState('')
  const [query, setQuery] = useState('')
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const limitReached = maxItems !== undefined && selectedUrls.length >= maxItems

  const loadMedia = useCallback(async (activeQuery: string, activePage: number) => {
    setLoading(true)
    setError('')
    try {
      const response = await adminService.media(activeQuery, activePage)
      setItems(response.items)
      setPagination(response.pagination)
    } catch (loadError) {
      setError(getErrorMessage(loadError, 'Không thể tải thư viện ảnh.'))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (isOpen) void loadMedia(query, page)
  }, [isOpen, loadMedia, page, query])

  useEffect(() => {
    if (!isOpen) return

    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose()
    }
    window.addEventListener('keydown', handleKeyDown)

    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', handleKeyDown)
    }
  }, [isOpen, onClose])

  if (!isOpen) return null

  const search = () => {
    const nextQuery = draftQuery.trim()
    if (query === nextQuery && page === 1) {
      void loadMedia(nextQuery, 1)
      return
    }
    setPage(1)
    setQuery(nextQuery)
  }

  const select = (url: string) => {
    if (!selectedUrls.includes(url)) {
      if (limitReached) {
        toast.error(`Chỉ được chọn tối đa ${maxItems} ảnh.`)
        return
      }
      onSelect(url)
    }
    if (!multiple) onClose()
  }

  return createPortal(
    <div
      className="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-6"
      role="dialog"
      aria-modal="true"
      aria-label="Thư viện ảnh"
    >
      <button
        type="button"
        className="absolute inset-0 cursor-default bg-slate-950/65 backdrop-blur-sm"
        onClick={onClose}
        aria-label="Đóng thư viện ảnh"
      />
      <div className="relative z-[101] flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-3xl bg-white shadow-2xl">
        <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4 sm:px-7">
          <div>
            <h3 className="text-lg font-bold text-slate-900">Ảnh trong dữ liệu</h3>
            <p className="mt-1 text-sm text-slate-500">
              Chọn lại ảnh đã upload hoặc đang được sử dụng.
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
            aria-label="Đóng"
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:px-7">
          <div className="relative min-w-0 flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              value={draftQuery}
              onChange={(event) => setDraftQuery(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter') {
                  event.preventDefault()
                  search()
                }
              }}
              placeholder="Tìm theo tên file hoặc URL"
              className="w-full rounded-xl border border-slate-300 py-2.5 pl-10 pr-4 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            />
          </div>
          <button
            type="button"
            onClick={search}
            className="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700"
          >
            Tìm ảnh
          </button>
        </div>

        <div className="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-7">
          {multiple && limitReached && (
            <div className="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-700">
              Đã đủ {maxItems} ảnh. Bỏ bớt một ảnh trong gallery để chọn ảnh khác.
            </div>
          )}
          {loading ? (
            <div className="flex min-h-64 items-center justify-center text-sm text-slate-500">
              <LoaderCircle className="mr-2 h-5 w-5 animate-spin" /> Đang tải thư viện...
            </div>
          ) : error ? (
            <div className="rounded-2xl bg-red-50 p-5 text-sm text-red-600">{error}</div>
          ) : items.length === 0 ? (
            <div className="flex min-h-64 flex-col items-center justify-center text-center text-slate-500">
              <Images className="mb-3 h-9 w-9 text-slate-300" />
              <p className="font-medium text-slate-700">Chưa tìm thấy ảnh phù hợp</p>
              <p className="mt-1 text-sm">Bạn có thể tải một ảnh mới từ máy.</p>
            </div>
          ) : (
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
              {items.map((asset) => {
                const selected = selectedUrls.includes(asset.url)
                const disabled = limitReached && !selected
                return (
                  <button
                    key={`${asset.id}-${asset.url}`}
                    type="button"
                    onClick={() => select(asset.url)}
                    disabled={disabled}
                    className={`group overflow-hidden rounded-2xl border bg-white text-left transition duration-200 hover:-translate-y-0.5 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-45 disabled:hover:translate-y-0 disabled:hover:shadow-none ${selected ? 'border-blue-500 ring-2 ring-blue-100' : 'border-slate-200 hover:border-blue-300'}`}
                  >
                    <div className="relative aspect-square overflow-hidden bg-slate-100">
                      <SafeImage
                        src={asset.url}
                        alt={asset.filename || 'Ảnh trong thư viện'}
                        className="h-full w-full object-contain transition duration-200 group-hover:scale-[1.02]"
                      />
                      {selected && (
                        <span className="absolute right-2 top-2 flex h-7 w-7 items-center justify-center rounded-full bg-blue-600 text-white shadow-sm">
                          <Check className="h-4 w-4" />
                        </span>
                      )}
                    </div>
                    <div className="min-w-0 p-3">
                      <p className="truncate text-xs font-semibold text-slate-800">
                        {asset.filename || 'Ảnh dữ liệu'}
                      </p>
                      <p className="mt-1 truncate text-[11px] text-slate-500">
                        {asset.width && asset.height
                          ? `${asset.width} × ${asset.height}`
                          : asset.source === 'uploaded'
                            ? 'Đã upload'
                            : 'Trong dữ liệu'}
                        {asset.usage_count > 0 ? ` · dùng ${asset.usage_count} nơi` : ''}
                      </p>
                    </div>
                  </button>
                )
              })}
            </div>
          )}
        </div>

        <div className="flex items-center justify-between border-t border-slate-200 px-5 py-4 text-sm sm:px-7">
          <span className="text-slate-500">
            {pagination.total} ảnh · trang {pagination.page}/{Math.max(1, pagination.last_page)}
          </span>
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => setPage((current) => Math.max(1, current - 1))}
              disabled={loading || page <= 1}
              className="rounded-lg border border-slate-300 p-2 text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
              aria-label="Trang trước"
            >
              <ChevronLeft className="h-4 w-4" />
            </button>
            <button
              type="button"
              onClick={() => setPage((current) => Math.min(pagination.last_page, current + 1))}
              disabled={loading || page >= pagination.last_page}
              className="rounded-lg border border-slate-300 p-2 text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
              aria-label="Trang sau"
            >
              <ChevronRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>
    </div>,
    document.body
  )
}

export function ImageUploader({
  onUploaded,
  onClear,
  label = 'Tải từ máy',
  usage = 'general',
  value,
  selectedUrls,
  multiple = false,
  aspect = 'landscape',
  maxItems,
}: ImageUploaderProps) {
  const inputRef = useRef<HTMLInputElement | null>(null)
  const [uploading, setUploading] = useState(false)
  const [uploadProgress, setUploadProgress] = useState({ current: 0, total: 0 })
  const [libraryOpen, setLibraryOpen] = useState(false)
  const currentUrls = useMemo(() => selectedUrls ?? (value ? [value] : []), [selectedUrls, value])
  const limitReached = maxItems !== undefined && currentUrls.length >= maxItems

  const handleChange = async (event: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(event.target.files || [])
    if (files.length === 0) return

    if (maxItems !== undefined) {
      const remainingSlots = Math.max(0, maxItems - currentUrls.length)
      if (remainingSlots === 0) {
        toast.error(`Gallery đã đủ ${maxItems} ảnh. Hãy bỏ bớt ảnh trước khi upload.`)
        if (inputRef.current) inputRef.current.value = ''
        return
      }
      if (files.length > remainingSlots) {
        toast.error(`Bạn chỉ còn có thể thêm ${remainingSlots} ảnh. Vui lòng chọn lại.`)
        if (inputRef.current) inputRef.current.value = ''
        return
      }
    }

    setUploading(true)
    setUploadProgress({ current: 0, total: files.length })
    let successCount = 0

    try {
      for (let index = 0; index < files.length; index += 1) {
        const file = files[index]
        setUploadProgress({ current: index + 1, total: files.length })

        try {
          const normalized = await prepareImageForUpload(file)
          const response = await adminService.uploadImage(normalized, usage)
          onUploaded(response.url)
          successCount += 1
        } catch (error) {
          toast.error(`${file.name}: ${getErrorMessage(error, 'Không thể xử lý hoặc upload ảnh.')}`)
        }
      }

      if (successCount > 0) {
        toast.success(
          successCount > 1 ? `Đã upload ${successCount} ảnh.` : 'Upload ảnh thành công.'
        )
      }
    } finally {
      setUploading(false)
      setUploadProgress({ current: 0, total: 0 })
      if (inputRef.current) inputRef.current.value = ''
    }
  }

  return (
    <div className="space-y-3">
      {!multiple && value && (
        <div
          className={`relative overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 ${aspectClasses[aspect]}`}
        >
          <SafeImage src={value} alt="Ảnh đang chọn" className="h-full w-full object-contain" />
          {onClear && (
            <button
              type="button"
              onClick={onClear}
              className="absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-full bg-white/95 text-slate-600 shadow-sm transition hover:bg-red-50 hover:text-red-600"
              aria-label="Bỏ ảnh đang chọn"
            >
              <Trash2 className="h-4 w-4" />
            </button>
          )}
        </div>
      )}

      <input
        ref={inputRef}
        type="file"
        accept={ACCEPTED_IMAGE_INPUT}
        multiple={multiple}
        className="hidden"
        onChange={handleChange}
      />

      <div className="flex flex-wrap items-center gap-2">
        <button
          type="button"
          onClick={() => inputRef.current?.click()}
          disabled={uploading || limitReached}
          className="inline-flex items-center gap-2 rounded-xl border border-dashed border-blue-300 px-3.5 py-2.5 text-sm font-semibold text-blue-700 transition hover:border-blue-500 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50"
        >
          {uploading ? (
            <LoaderCircle className="h-4 w-4 animate-spin" />
          ) : (
            <Upload className="h-4 w-4" />
          )}
          {uploading ? `Đang xử lý ${uploadProgress.current}/${uploadProgress.total}` : label}
        </button>
        <button
          type="button"
          onClick={() => setLibraryOpen(true)}
          disabled={uploading || limitReached}
          className="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-blue-300 hover:bg-slate-50 hover:text-blue-700 disabled:opacity-50"
        >
          <Images className="h-4 w-4" />
          Ảnh trong dữ liệu
        </button>
        {multiple && currentUrls.length > 0 && (
          <span
            className={`text-xs ${limitReached ? 'font-semibold text-amber-700' : 'text-slate-500'}`}
          >
            Đã chọn {currentUrls.length}
            {maxItems ? `/${maxItems}` : ''} ảnh
          </span>
        )}
      </div>

      <p className="text-xs leading-5 text-slate-500">
        JPEG, PNG hoặc WEBP. Ảnh được giữ đúng tỉ lệ, tự xoay và tối ưu dưới 1,8 MB trước khi tải
        lên.
      </p>

      <MediaLibrary
        isOpen={libraryOpen}
        onClose={() => setLibraryOpen(false)}
        onSelect={onUploaded}
        selectedUrls={currentUrls}
        multiple={multiple}
        maxItems={maxItems}
      />
    </div>
  )
}
