import { useEffect, useState } from 'react'
import { ImageOff } from 'lucide-react'

interface SafeImageProps extends React.ImgHTMLAttributes<HTMLImageElement> {
  fallbackLabel?: string
}

export function SafeImage({
  src,
  alt,
  className = '',
  fallbackLabel = 'Không thể hiển thị ảnh',
  onError,
  ...props
}: SafeImageProps) {
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    setFailed(false)
  }, [src])

  if (!src || failed) {
    return (
      <div
        className={`flex items-center justify-center bg-slate-100 text-slate-400 ${className}`}
        role="img"
        aria-label={fallbackLabel}
      >
        <ImageOff className="h-6 w-6" aria-hidden="true" />
      </div>
    )
  }

  return (
    <img
      src={src}
      alt={alt}
      className={className}
      {...props}
      onError={(event) => {
        setFailed(true)
        onError?.(event)
      }}
    />
  )
}
