<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class ImageReference
{
    public const MAX_LENGTH = 255;
    public const MAX_GALLERY_ITEMS = 24;

    public static function normalizeNullable(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return self::normalizeRequired($value);
    }

    public static function normalizeRequired(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Đường dẫn ảnh phải là chuỗi.');
        }

        $url = trim($value);

        if ($url === '') {
            throw new InvalidArgumentException('Đường dẫn ảnh không được để trống.');
        }

        self::assertValidUtf8($url);

        if (mb_strlen($url, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Đường dẫn ảnh tối đa 255 ký tự.');
        }

        $decoded = self::decodeForValidation($url);

        if (self::containsControlCharacters($url) || self::containsControlCharacters($decoded)) {
            throw new InvalidArgumentException('Đường dẫn ảnh chứa ký tự điều khiển không hợp lệ.');
        }

        if (str_starts_with($url, '/uploads/')) {
            return self::normalizeLocalUploadPath($url);
        }

        return self::normalizeHttpsUrl($url);
    }

    public static function normalizeGallery(mixed $images): array
    {
        if (!is_array($images)) {
            throw new InvalidArgumentException('Danh sách ảnh sản phẩm phải là mảng.');
        }

        if (count($images) > self::MAX_GALLERY_ITEMS) {
            throw new InvalidArgumentException('Mỗi sản phẩm được dùng tối đa 24 ảnh.');
        }

        $normalized = [];
        $seen = [];

        foreach ($images as $index => $image) {
            if (is_string($image)) {
                $url = self::normalizeRequired($image);
                $altText = null;
            } elseif (is_array($image)) {
                try {
                    $url = self::normalizeRequired($image['image_url'] ?? null);
                } catch (InvalidArgumentException $exception) {
                    throw new InvalidArgumentException(sprintf(
                        'Ảnh sản phẩm thứ %d: %s',
                        $index + 1,
                        $exception->getMessage()
                    ));
                }

                $altText = self::normalizeAltText($image['alt_text'] ?? null, $index);
            } else {
                throw new InvalidArgumentException(sprintf('Ảnh sản phẩm thứ %d không hợp lệ.', $index + 1));
            }

            $key = hash('sha256', $url);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = [
                'image_url' => $url,
                'alt_text' => $altText,
                'is_primary' => false,
                'display_order' => count($normalized) + 1,
            ];
        }

        if ($normalized !== []) {
            $normalized[0]['is_primary'] = true;
        }

        return $normalized;
    }

    private static function normalizeLocalUploadPath(string $url): string
    {
        if (str_contains($url, '\\')) {
            throw new InvalidArgumentException('Đường dẫn ảnh upload không hợp lệ.');
        }

        $parts = parse_url($url);

        if (!is_array($parts)
            || !isset($parts['path'])
            || isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new InvalidArgumentException('Ảnh trong thư mục uploads không được chứa query hoặc fragment.');
        }

        $decodedPath = self::decodeForValidation((string) $parts['path']);

        if (!str_starts_with($decodedPath, '/uploads/') || str_contains($decodedPath, '\\')) {
            throw new InvalidArgumentException('Đường dẫn ảnh upload không hợp lệ.');
        }

        $relativePath = substr($decodedPath, strlen('/uploads/'));
        $segments = explode('/', $relativePath);

        if ($relativePath === ''
            || in_array('', $segments, true)
            || in_array('.', $segments, true)
            || in_array('..', $segments, true)) {
            throw new InvalidArgumentException('Đường dẫn ảnh upload chứa thành phần không an toàn.');
        }

        $normalized = '/uploads/' . implode('/', array_map('rawurlencode', $segments));

        if (strlen($normalized) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Đường dẫn ảnh tối đa 255 ký tự.');
        }

        return $normalized;
    }

    private static function normalizeHttpsUrl(string $url): string
    {
        $parts = parse_url($url);

        if (!is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || strtolower((string) $parts['scheme']) !== 'https'
            || isset($parts['user'])
            || isset($parts['pass'])
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Ảnh phải dùng URL HTTPS hoặc đường dẫn /uploads/... an toàn.');
        }

        $decodedPath = self::decodeForValidation((string) ($parts['path'] ?? ''));
        $segments = explode('/', trim($decodedPath, '/'));

        if (in_array('.', $segments, true) || in_array('..', $segments, true)) {
            throw new InvalidArgumentException('URL ảnh chứa thành phần đường dẫn không an toàn.');
        }

        return $url;
    }

    private static function normalizeAltText(mixed $value, int $index): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException(sprintf('Mô tả ảnh thứ %d không phải UTF-8 hợp lệ.', $index + 1));
        }

        $value = trim($value);

        if (mb_strlen($value, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('Mô tả ảnh thứ %d tối đa 255 ký tự.', $index + 1));
        }

        if (self::containsControlCharacters($value)) {
            throw new InvalidArgumentException(sprintf('Mô tả ảnh thứ %d chứa ký tự không hợp lệ.', $index + 1));
        }

        return $value !== '' ? $value : null;
    }

    private static function assertValidUtf8(string $value): void
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('Đường dẫn ảnh không phải UTF-8 hợp lệ.');
        }
    }

    private static function decodeForValidation(string $value): string
    {
        $decoded = $value;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $next = rawurldecode($decoded);
            self::assertValidUtf8($next);

            if (self::containsControlCharacters($next)) {
                throw new InvalidArgumentException('Đường dẫn ảnh chứa ký tự điều khiển không hợp lệ.');
            }

            if ($next === $decoded) {
                return $decoded;
            }

            $decoded = $next;
        }

        throw new InvalidArgumentException('Đường dẫn ảnh được mã hóa quá nhiều lớp.');
    }

    private static function containsControlCharacters(string $value): bool
    {
        return preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
    }
}
