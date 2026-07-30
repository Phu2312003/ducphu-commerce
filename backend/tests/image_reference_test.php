<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Support\ImageReference;
use App\Support\Validator;

function reference_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$https = 'https://images.example.test/photo.jpg?w=1200&fit=crop';
reference_test_assert(ImageReference::normalizeRequired($https) === $https, 'Valid HTTPS image was changed.');
reference_test_assert(
    ImageReference::normalizeRequired('/uploads/2026/07/ảnh đẹp.webp') === '/uploads/2026/07/%E1%BA%A3nh%20%C4%91%E1%BA%B9p.webp',
    'Local upload path was not canonicalized.'
);
reference_test_assert(ImageReference::normalizeNullable('') === null, 'Empty optional image was not normalized to null.');

$invalidReferences = [
    'http://images.example.test/insecure.jpg',
    'data:image/png;base64,AAAA',
    'blob:https://example.test/id',
    'javascript:alert(1)',
    'https://user:pass@example.test/private.jpg',
    'https://images.example.test/%FF.jpg',
    'https://images.example.test/bad%0Aname.jpg',
    '/uploads/../app-backend/.env',
    '/uploads/%2e%2e/app-backend/.env',
    '/uploads/%252e%252e/app-backend/.env',
    '/uploads/2026/07/photo.jpg?download=1',
    '/uploads/2026/07/photo.jpg#fragment',
    str_repeat('a', 256),
];

foreach ($invalidReferences as $reference) {
    $rejected = false;

    try {
        ImageReference::normalizeRequired($reference);
    } catch (InvalidArgumentException) {
        $rejected = true;
    }

    reference_test_assert($rejected, 'Unsafe image reference was accepted: ' . substr($reference, 0, 80));
}

$gallery = ImageReference::normalizeGallery([
    '/uploads/2026/07/one.webp',
    ['image_url' => '/uploads/2026/07/one.webp', 'is_primary' => false, 'display_order' => 99],
    ['image_url' => $https, 'alt_text' => 'Ảnh thứ hai', 'is_primary' => true],
]);

reference_test_assert(count($gallery) === 2, 'Gallery URLs were not deduplicated.');
reference_test_assert($gallery[0]['is_primary'] === true && $gallery[1]['is_primary'] === false, 'First gallery item was not forced primary.');
reference_test_assert($gallery[0]['display_order'] === 1 && $gallery[1]['display_order'] === 2, 'Gallery order was not canonicalized.');

$tooManyRejected = false;

try {
    ImageReference::normalizeGallery(array_fill(0, 25, '/uploads/2026/07/photo.webp'));
} catch (InvalidArgumentException) {
    $tooManyRejected = true;
}

reference_test_assert($tooManyRejected, 'Gallery item limit was not enforced.');

$validationErrors = Validator::validate(
    ['image_url' => 'http://images.example.test/insecure.jpg'],
    ['image_url' => ['required', 'image_reference']]
);
reference_test_assert(isset($validationErrors['image_url']), 'Validator did not expose image reference errors as 422-ready field errors.');

fwrite(STDOUT, "Image reference fixtures passed.\n");
