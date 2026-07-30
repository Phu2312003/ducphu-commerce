<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Services\MediaLibraryService;

function media_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function media_png_chunk(string $type, string $data): string
{
    return pack('N', strlen($data))
        . $type
        . $data
        . pack('N', crc32($type . $data));
}

function media_png_fixture(): string
{
    $pixels = "\x00\x33\x77\xbb\xff";

    return "\x89PNG\r\n\x1a\n"
        . media_png_chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0))
        . media_png_chunk('IDAT', gzcompress($pixels, 9))
        . media_png_chunk('IEND', '');
}

function remove_media_test_directory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($directory);
}

$temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shoppedducphu-media-' . bin2hex(random_bytes(8));
$datedDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . '2026' . DIRECTORY_SEPARATOR . '07';

if (!mkdir($datedDirectory, 0700, true) && !is_dir($datedDirectory)) {
    throw new RuntimeException('Could not create media test directory.');
}

try {
    file_put_contents($datedDirectory . DIRECTORY_SEPARATOR . 'local.png', media_png_fixture());

    $service = new MediaLibraryService($temporaryDirectory, 'https://example.test/uploads');
    $result = $service->paginate([
        [
            'url' => 'https://example.test/uploads/2026/07/local.png',
            'resource' => 'product',
            'resource_id' => '1',
            'field' => 'image_url',
        ],
        [
            'url' => '/uploads/2026/07/local.png',
            'resource' => 'category',
            'resource_id' => '2',
            'field' => 'image_url',
        ],
        [
            'url' => 'https://images.example.test/photo.jpg',
            'resource' => 'banner',
            'resource_id' => '3',
            'field' => 'image_url',
        ],
        [
            'url' => 'https://images.example.test/photo.jpg',
            'resource' => 'news',
            'resource_id' => '4',
            'field' => 'thumbnail_url',
        ],
        ['url' => 'javascript:alert(1)', 'resource' => 'page', 'resource_id' => '5', 'field' => 'banner_url'],
        ['url' => 'data:image/png;base64,AAAA', 'resource' => 'setting', 'resource_id' => 'site_logo', 'field' => 'setting_value'],
        ['url' => 'https://user:pass@example.test/private.jpg', 'resource' => 'page', 'resource_id' => '6', 'field' => 'banner_url'],
        ['url' => '/uploads/../index.php', 'resource' => 'page', 'resource_id' => '7', 'field' => 'banner_url'],
        ['url' => '/uploads/%2e%2e/index.php', 'resource' => 'page', 'resource_id' => '8', 'field' => 'banner_url'],
        ['url' => 'https://images.example.test/bad%0Aname.jpg', 'resource' => 'page', 'resource_id' => '9', 'field' => 'banner_url'],
        ['url' => 'https://images.example.test/%FF.jpg', 'resource' => 'page', 'resource_id' => '10', 'field' => 'banner_url'],
        ['url' => 'http://images.example.test/insecure.jpg', 'resource' => 'page', 'resource_id' => '11', 'field' => 'banner_url'],
    ], 1, 40);

    media_test_assert($result['pagination']['total'] === 2, 'Unsafe or duplicate database media was not filtered.');

    $itemsByUrl = [];
    foreach ($result['items'] as $item) {
        $itemsByUrl[$item['url']] = $item;
    }

    $local = $itemsByUrl['https://example.test/uploads/2026/07/local.png'] ?? null;
    $remote = $itemsByUrl['https://images.example.test/photo.jpg'] ?? null;

    media_test_assert(is_array($local) && $local['source'] === 'uploaded', 'Local upload was not discovered.');
    media_test_assert($local['usage_count'] === 2, 'Local upload usages were not merged.');
    media_test_assert(is_array($remote) && $remote['source'] === 'database', 'Remote database reference was not listed.');
    media_test_assert($remote['usage_count'] === 2, 'Remote duplicate references were not deduplicated.');
    media_test_assert($remote['width'] === null && $remote['height'] === null, 'Remote image was unexpectedly inspected or fetched.');

    $searchResult = $service->paginate([], 1, 40, 'local.png');
    media_test_assert($searchResult['pagination']['total'] === 1, 'Media filename search failed.');

    fwrite(STDOUT, "Media library fixtures passed.\n");
} finally {
    remove_media_test_directory($temporaryDirectory);
}
