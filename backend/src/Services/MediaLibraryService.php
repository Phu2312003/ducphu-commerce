<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\ImageReference;
use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class MediaLibraryService
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    private int $maxScannedFiles;

    public function __construct(
        private readonly ?string $uploadRoot = null,
        private readonly ?string $uploadsBaseUrl = null
    ) {
        $configuredLimit = (int) env('MEDIA_SCAN_MAX_FILES', 5000);
        $this->maxScannedFiles = $configuredLimit > 0 ? min($configuredLimit, 20000) : 5000;
    }

    public function paginate(array $references, int $page = 1, int $perPage = 40, string $query = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $query = mb_strtolower(trim($query), 'UTF-8');
        $itemsByUrl = [];

        foreach ($this->scanUploads() as $item) {
            $itemsByUrl[$this->urlKey($item['url'])] = $item;
        }

        foreach ($references as $reference) {
            $url = $this->normalizeReferenceUrl((string) ($reference['url'] ?? ''));

            if ($url === '') {
                continue;
            }

            $key = $this->urlKey($url);

            if (!isset($itemsByUrl[$key])) {
                $itemsByUrl[$key] = [
                    'id' => hash('sha256', $url),
                    'url' => $url,
                    'filename' => $this->filenameFromUrl($url),
                    'source' => 'database',
                    'mime_type' => null,
                    'width' => null,
                    'height' => null,
                    'size' => null,
                    'created_at' => null,
                    'usages' => [],
                    'usage_count' => 0,
                ];
            }

            $usage = [
                'resource' => (string) ($reference['resource'] ?? ''),
                'resource_id' => (string) ($reference['resource_id'] ?? ''),
                'field' => (string) ($reference['field'] ?? ''),
            ];
            $usageKey = implode('|', $usage);
            $existingUsageKeys = array_map(
                static fn (array $existing): string => implode('|', $existing),
                $itemsByUrl[$key]['usages']
            );

            if (!in_array($usageKey, $existingUsageKeys, true)) {
                $itemsByUrl[$key]['usages'][] = $usage;
                $itemsByUrl[$key]['usage_count'] = count($itemsByUrl[$key]['usages']);
            }
        }

        $items = array_values($itemsByUrl);

        if ($query !== '') {
            $items = array_values(array_filter($items, static function (array $item) use ($query): bool {
                $haystack = mb_strtolower((string) $item['filename'] . ' ' . (string) $item['url'], 'UTF-8');
                return str_contains($haystack, $query);
            }));
        }

        usort($items, static function (array $left, array $right): int {
            $leftCreated = (string) ($left['created_at'] ?? '');
            $rightCreated = (string) ($right['created_at'] ?? '');

            if ($leftCreated !== $rightCreated) {
                return strcmp($rightCreated, $leftCreated);
            }

            return strcmp((string) $left['url'], (string) $right['url']);
        });

        $total = count($items);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($items, $offset, $perPage),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }

    private function scanUploads(): array
    {
        $root = $this->uploadRoot ?? storage_upload_path();

        if (!is_dir($root)) {
            return [];
        }

        $resolvedRoot = realpath($root);

        if ($resolvedRoot === false) {
            throw new RuntimeException('Không thể truy cập thư mục uploads.');
        }

        $items = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($resolvedRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        $scannedFiles = 0;

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }

            $scannedFiles++;

            if ($scannedFiles > $this->maxScannedFiles) {
                break;
            }

            $path = $file->getPathname();
            $relativePath = str_replace('\\', '/', substr($path, strlen($resolvedRoot) + 1));

            if (!mb_check_encoding($relativePath, 'UTF-8')
                || !mb_check_encoding(basename($relativePath), 'UTF-8')) {
                continue;
            }

            $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

            if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                continue;
            }

            $imageInfo = @getimagesize($path);

            if (!is_array($imageInfo) || !in_array((string) ($imageInfo['mime'] ?? ''), self::ALLOWED_MIME_TYPES, true)) {
                continue;
            }

            $url = $this->uploadedFileUrl($relativePath);
            $modifiedAt = $file->getMTime();

            $items[] = [
                'id' => hash('sha256', $url),
                'url' => $url,
                'filename' => basename($relativePath),
                'source' => 'uploaded',
                'mime_type' => (string) $imageInfo['mime'],
                'width' => (int) $imageInfo[0],
                'height' => (int) $imageInfo[1],
                'size' => (int) $file->getSize(),
                'created_at' => $modifiedAt > 0 ? gmdate(DATE_ATOM, $modifiedAt) : null,
                'usages' => [],
                'usage_count' => 0,
            ];
        }

        return $items;
    }

    private function uploadedFileUrl(string $relativePath): string
    {
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $relativePath)));
        $base = $this->uploadsBaseUrl !== null
            ? rtrim($this->uploadsBaseUrl, '/')
            : rtrim(asset_url('uploads'), '/');

        return $base . '/' . $encodedPath;
    }

    private function normalizeReferenceUrl(string $url): string
    {
        try {
            $normalized = ImageReference::normalizeRequired($url);
        } catch (InvalidArgumentException) {
            return '';
        }

        if (str_starts_with($normalized, '/uploads/')) {
            return rtrim($this->uploadsBaseUrl ?? asset_url('uploads'), '/')
                . substr($normalized, strlen('/uploads'));
        }

        return $normalized;
    }

    private function urlKey(string $url): string
    {
        return hash('sha256', trim($url));
    }

    private function filenameFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $filename = is_string($path) ? basename($path) : '';
        $decoded = rawurldecode($filename !== '' ? $filename : 'database-image');

        return mb_check_encoding($decoded, 'UTF-8') ? $decoded : 'database-image';
    }
}
