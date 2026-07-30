<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

final class ImageProcessor
{
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private int $maxBytes;
    private int $maxEdge;
    private int $maxPixels;
    private int $outputMaxEdge;
    private int $webpQuality;
    private ?int $memoryLimitOverride;

    public function __construct(array $limits = [])
    {
        $this->maxBytes = $this->positiveInt($limits['max_bytes'] ?? env('UPLOAD_MAX_BYTES', 12 * 1024 * 1024), 12 * 1024 * 1024);
        $this->maxEdge = $this->positiveInt($limits['max_edge'] ?? env('UPLOAD_MAX_EDGE', 12000), 12000);
        $this->maxPixels = $this->positiveInt($limits['max_pixels'] ?? env('UPLOAD_MAX_PIXELS', 20000000), 20000000);
        $this->outputMaxEdge = $this->positiveInt($limits['output_max_edge'] ?? env('UPLOAD_OUTPUT_MAX_EDGE', 2400), 2400);
        $quality = (int) ($limits['webp_quality'] ?? env('UPLOAD_WEBP_QUALITY', 84));
        $this->webpQuality = max(1, min(100, $quality));
        $this->memoryLimitOverride = array_key_exists('memory_limit_bytes', $limits)
            ? (int) $limits['memory_limit_bytes']
            : null;
    }

    public function inspectFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('Không thể đọc tệp ảnh tạm. Vui lòng chọn lại ảnh.');
        }

        $size = filesize($path);

        if ($size === false || $size <= 0) {
            throw new InvalidArgumentException('Tệp ảnh rỗng hoặc không hợp lệ.');
        }

        if ($size > $this->maxBytes) {
            throw new InvalidArgumentException(sprintf(
                'Dung lượng ảnh vượt quá giới hạn %s MB.',
                $this->formatMegabytes($this->maxBytes)
            ));
        }

        if (!class_exists(\finfo::class)) {
            throw new RuntimeException('PHP chưa bật extension fileinfo. Hãy bật fileinfo trong cPanel trước khi upload ảnh.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = (string) $finfo->file($path);

        if (!array_key_exists($mimeType, self::MIME_EXTENSIONS)) {
            throw new InvalidArgumentException('Chỉ chấp nhận ảnh JPEG, PNG hoặc WEBP.');
        }

        $imageInfo = @getimagesize($path);

        if (!is_array($imageInfo) || !isset($imageInfo[0], $imageInfo[1])) {
            throw new InvalidArgumentException('Nội dung tệp không phải ảnh hợp lệ.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $decodedMime = (string) ($imageInfo['mime'] ?? '');

        if ($width <= 0 || $height <= 0 || $decodedMime !== $mimeType) {
            throw new InvalidArgumentException('Định dạng và nội dung tệp ảnh không khớp.');
        }

        if ($width > $this->maxEdge || $height > $this->maxEdge) {
            throw new InvalidArgumentException(sprintf(
                'Cạnh ảnh tối đa là %d px. Ảnh đã chọn có kích thước %d x %d px.',
                $this->maxEdge,
                $width,
                $height
            ));
        }

        if ($height > $this->maxPixels || $width > intdiv($this->maxPixels, $height)) {
            throw new InvalidArgumentException(sprintf(
                'Ảnh vượt quá giới hạn %s triệu điểm ảnh.',
                rtrim(rtrim(number_format($this->maxPixels / 1000000, 2, '.', ''), '0'), '.')
            ));
        }

        return [
            'mime_type' => $mimeType,
            'extension' => self::MIME_EXTENSIONS[$mimeType],
            'size' => (int) $size,
            'width' => $width,
            'height' => $height,
        ];
    }

    public function hasGd(): bool
    {
        return function_exists('imagecreatetruecolor')
            && function_exists('imagecopyresampled')
            && function_exists('imagesx')
            && function_exists('imagesy')
            && function_exists('imagedestroy');
    }

    public function canReencode(array $source): bool
    {
        if (!$this->hasGd() || !$this->hasDecoder((string) ($source['mime_type'] ?? ''))) {
            return false;
        }

        return function_exists('imagewebp')
            || (($source['mime_type'] ?? '') === 'image/jpeg' && function_exists('imagejpeg'))
            || function_exists('imagepng');
    }

    public function outputExtension(array $source): string
    {
        if (!$this->canReencode($source)) {
            return (string) $source['extension'];
        }

        if (function_exists('imagewebp')) {
            return 'webp';
        }

        if (($source['mime_type'] ?? '') === 'image/jpeg' && function_exists('imagejpeg')) {
            return 'jpg';
        }

        if (function_exists('imagepng')) {
            return 'png';
        }

        return (string) $source['extension'];
    }

    public function process(string $sourcePath, string $destinationPath, array $source): array
    {
        if (!$this->canReencode($source)) {
            if (max((int) $source['width'], (int) $source['height']) > $this->outputMaxEdge) {
                $capability = $this->hasGd()
                    ? 'GD trên máy chủ chưa hỗ trợ giải mã hoặc mã hóa định dạng ' . (string) $source['mime_type']
                    : 'PHP chưa bật extension GD';

                throw new InvalidArgumentException(sprintf(
                    'Ảnh lớn hơn %d px nhưng %s. Hãy bật đầy đủ GD trong cPanel hoặc thu nhỏ ảnh trước khi upload.',
                    $this->outputMaxEdge,
                    $capability
                ));
            }

            $this->atomicCopy($sourcePath, $destinationPath);

            return [
                'mime_type' => (string) $source['mime_type'],
                'size' => (int) (filesize($destinationPath) ?: 0),
                'width' => (int) $source['width'],
                'height' => (int) $source['height'],
                'normalized' => false,
            ];
        }

        return $this->reencodeWithGd($sourcePath, $destinationPath, $source);
    }

    private function reencodeWithGd(string $sourcePath, string $destinationPath, array $source): array
    {
        $this->assertGdMemoryAvailable($source);
        $sourceImage = $this->decodeSource($sourcePath, (string) $source['mime_type']);

        if ($sourceImage === false) {
            throw new InvalidArgumentException('GD không thể giải mã ảnh này. Hãy lưu lại ảnh dưới dạng JPEG, PNG hoặc WEBP.');
        }

        try {
            if (($source['mime_type'] ?? '') === 'image/jpeg') {
                $sourceImage = $this->applyJpegOrientation($sourcePath, $sourceImage);
            }

            $sourceWidth = imagesx($sourceImage);
            $sourceHeight = imagesy($sourceImage);
            $scale = min(1, $this->outputMaxEdge / max($sourceWidth, $sourceHeight));
            $targetWidth = max(1, (int) round($sourceWidth * $scale));
            $targetHeight = max(1, (int) round($sourceHeight * $scale));
            $targetImage = imagecreatetruecolor($targetWidth, $targetHeight);

            if ($targetImage === false) {
                throw new RuntimeException('Không đủ bộ nhớ để tạo ảnh đã chuẩn hóa.');
            }

            try {
                imagealphablending($targetImage, false);
                imagesavealpha($targetImage, true);
                $transparent = imagecolorallocatealpha($targetImage, 0, 0, 0, 127);
                imagefilledrectangle($targetImage, 0, 0, $targetWidth, $targetHeight, $transparent);

                if (!imagecopyresampled(
                    $targetImage,
                    $sourceImage,
                    0,
                    0,
                    0,
                    0,
                    $targetWidth,
                    $targetHeight,
                    $sourceWidth,
                    $sourceHeight
                )) {
                    throw new RuntimeException('Không thể resize ảnh.');
                }

                $temporaryPath = $destinationPath . '.part-' . bin2hex(random_bytes(6));

                try {
                    if (!$this->writeImage($targetImage, $temporaryPath, pathinfo($destinationPath, PATHINFO_EXTENSION))) {
                        throw new RuntimeException('Không thể ghi ảnh đã chuẩn hóa.');
                    }

                    if (!rename($temporaryPath, $destinationPath)) {
                        throw new RuntimeException('Không thể hoàn tất việc lưu ảnh.');
                    }
                } finally {
                    if (isset($temporaryPath) && is_file($temporaryPath)) {
                        @unlink($temporaryPath);
                    }
                }
            } finally {
                imagedestroy($targetImage);
            }
        } finally {
            imagedestroy($sourceImage);
        }

        @chmod($destinationPath, 0644);
        $outputInfo = @getimagesize($destinationPath);

        if (!is_array($outputInfo)) {
            @unlink($destinationPath);
            throw new RuntimeException('Ảnh sau khi chuẩn hóa không hợp lệ.');
        }

        return [
            'mime_type' => (string) ($outputInfo['mime'] ?? 'application/octet-stream'),
            'size' => (int) (filesize($destinationPath) ?: 0),
            'width' => (int) $outputInfo[0],
            'height' => (int) $outputInfo[1],
            'normalized' => true,
        ];
    }

    private function hasDecoder(string $mimeType): bool
    {
        return match ($mimeType) {
            'image/jpeg' => function_exists('imagecreatefromjpeg'),
            'image/png' => function_exists('imagecreatefrompng'),
            'image/webp' => function_exists('imagecreatefromwebp'),
            default => false,
        };
    }

    private function decodeSource(string $path, string $mimeType): mixed
    {
        return match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
    }

    private function assertGdMemoryAvailable(array $source): void
    {
        $memoryLimit = $this->memoryLimitOverride ?? $this->iniBytes((string) ini_get('memory_limit'));

        if ($memoryLimit <= 0) {
            return;
        }

        $sourceWidth = (int) $source['width'];
        $sourceHeight = (int) $source['height'];
        $scale = min(1, $this->outputMaxEdge / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));
        $sourcePixels = $sourceWidth * $sourceHeight;
        $targetPixels = $targetWidth * $targetHeight;
        $estimatedBytes = (($sourcePixels + $targetPixels) * 8) + (16 * 1024 * 1024);
        $availableBytes = max(0, $memoryLimit - memory_get_usage(true));

        if ($estimatedBytes > $availableBytes) {
            throw new InvalidArgumentException(sprintf(
                'Ảnh cần khoảng %s MB bộ nhớ để xử lý nhưng PHP chỉ còn khoảng %s MB. Hãy thu nhỏ ảnh trên thiết bị hoặc tăng memory_limit trong cPanel.',
                $this->formatMegabytes($estimatedBytes),
                $this->formatMegabytes($availableBytes)
            ));
        }
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return -1;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return match ($unit) {
            'g' => (int) round($number * 1024 * 1024 * 1024),
            'm' => (int) round($number * 1024 * 1024),
            'k' => (int) round($number * 1024),
            default => (int) round($number),
        };
    }

    private function applyJpegOrientation(string $path, mixed $image): mixed
    {
        if (!function_exists('exif_read_data') || !function_exists('imagerotate')) {
            return $image;
        }

        $exif = @exif_read_data($path, 'IFD0', true);
        $orientation = (int) ($exif['IFD0']['Orientation'] ?? $exif['Orientation'] ?? 1);
        if (function_exists('imageflip')) {
            if (in_array($orientation, [2, 5, 7], true)) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            } elseif ($orientation === 4) {
                imageflip($image, IMG_FLIP_VERTICAL);
            }
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);
        return $rotated;
    }

    private function writeImage(mixed $image, string $path, string $extension): bool
    {
        return match ($extension) {
            'webp' => function_exists('imagewebp') && imagewebp($image, $path, $this->webpQuality),
            'jpg' => function_exists('imagejpeg') && imagejpeg($image, $path, $this->webpQuality),
            'png' => function_exists('imagepng') && imagepng($image, $path, 6),
            default => false,
        };
    }

    private function atomicCopy(string $sourcePath, string $destinationPath): void
    {
        $temporaryPath = $destinationPath . '.part-' . bin2hex(random_bytes(6));

        try {
            if (!copy($sourcePath, $temporaryPath)) {
                throw new RuntimeException('Không thể lưu ảnh upload.');
            }

            if (!rename($temporaryPath, $destinationPath)) {
                throw new RuntimeException('Không thể hoàn tất việc lưu ảnh.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }

        @chmod($destinationPath, 0644);
    }

    private function positiveInt(mixed $value, int $fallback): int
    {
        $parsed = (int) $value;
        return $parsed > 0 ? $parsed : $fallback;
    }

    private function formatMegabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1024 / 1024, 2, '.', ''), '0'), '.');
    }
}
