<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

use App\Services\ImageProcessor;

function image_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function png_chunk(string $type, string $data): string
{
    return pack('N', strlen($data))
        . $type
        . $data
        . pack('N', crc32($type . $data));
}

function png_fixture(int $width, int $height): string
{
    $row = "\x00" . str_repeat("\x22\x66\xaa\xff", $width);
    $pixels = str_repeat($row, $height);

    return "\x89PNG\r\n\x1a\n"
        . png_chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0))
        . png_chunk('IDAT', gzcompress($pixels, 9))
        . png_chunk('IEND', '');
}

function remove_image_test_directory(string $directory): void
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

$temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shoppedducphu-image-' . bin2hex(random_bytes(8));

if (!mkdir($temporaryDirectory, 0700, true) && !is_dir($temporaryDirectory)) {
    throw new RuntimeException('Could not create image test directory.');
}

try {
    $validPath = $temporaryDirectory . DIRECTORY_SEPARATOR . 'valid.png';
    file_put_contents($validPath, png_fixture(3, 2));

    $processor = new ImageProcessor([
        'max_bytes' => 1024 * 1024,
        'max_edge' => 5000,
        'max_pixels' => 20000000,
        'output_max_edge' => 2400,
        'webp_quality' => 84,
    ]);
    $inspected = $processor->inspectFile($validPath);

    image_test_assert($inspected['mime_type'] === 'image/png', 'Valid PNG MIME was not detected.');
    image_test_assert($inspected['width'] === 3 && $inspected['height'] === 2, 'Valid PNG dimensions were not detected.');

    $extension = $processor->outputExtension($inspected);
    $destination = $temporaryDirectory . DIRECTORY_SEPARATOR . 'processed.' . $extension;
    $processed = $processor->process($validPath, $destination, $inspected);

    image_test_assert(is_file($destination), 'Processed image was not written.');
    image_test_assert($processed['width'] === 3 && $processed['height'] === 2, 'Processed image dimensions changed unexpectedly.');
    image_test_assert($processed['normalized'] === $processor->canReencode($inspected), 'GD normalization flag is incorrect.');

    if (!$processor->canReencode($inspected)) {
        image_test_assert(hash_file('sha256', $validPath) === hash_file('sha256', $destination), 'No-GD fallback did not preserve the safe source image.');
    }

    $invalidPath = $temporaryDirectory . DIRECTORY_SEPARATOR . 'fake.jpg';
    file_put_contents($invalidPath, 'not an image');
    $invalidRejected = false;

    try {
        $processor->inspectFile($invalidPath);
    } catch (InvalidArgumentException) {
        $invalidRejected = true;
    }

    image_test_assert($invalidRejected, 'Fake JPEG was accepted.');

    $pixelLimitedProcessor = new ImageProcessor([
        'max_bytes' => 1024 * 1024,
        'max_edge' => 5000,
        'max_pixels' => 5,
        'output_max_edge' => 2400,
    ]);
    $pixelLimitRejected = false;

    try {
        $pixelLimitedProcessor->inspectFile($validPath);
    } catch (InvalidArgumentException) {
        $pixelLimitRejected = true;
    }

    image_test_assert($pixelLimitRejected, 'Pixel limit was not enforced.');

    $largePath = $temporaryDirectory . DIRECTORY_SEPARATOR . 'large.png';
    file_put_contents($largePath, png_fixture(3000, 1));
    $largeSource = $processor->inspectFile($largePath);
    $largeDestination = $temporaryDirectory . DIRECTORY_SEPARATOR . 'large-output.' . $processor->outputExtension($largeSource);

    if ($processor->canReencode($largeSource)) {
        $largeOutput = $processor->process($largePath, $largeDestination, $largeSource);
        image_test_assert($largeOutput['width'] === 2400, 'GD did not reduce the long edge to 2400px.');
        image_test_assert($largeOutput['normalized'] === true, 'GD output was not marked normalized.');
    } else {
        $gdRequired = false;

        try {
            $processor->process($largePath, $largeDestination, $largeSource);
        } catch (InvalidArgumentException $exception) {
            $gdRequired = str_contains($exception->getMessage(), 'GD');
        }

        image_test_assert($gdRequired, 'Large image did not return an actionable GD error.');
        image_test_assert(!is_file($largeDestination), 'Rejected large image left a destination file.');
    }

    $memoryCheck = new ReflectionMethod(ImageProcessor::class, 'assertGdMemoryAvailable');
    $memoryCheck->setAccessible(true);
    $lowMemoryProcessor = new ImageProcessor([
        'output_max_edge' => 2400,
        'memory_limit_bytes' => 64 * 1024 * 1024,
    ]);
    $memoryRejected = false;

    try {
        $memoryCheck->invoke($lowMemoryProcessor, [
            'width' => 2400,
            'height' => 2400,
        ]);
    } catch (ReflectionException $exception) {
        throw $exception;
    } catch (Throwable $exception) {
        $cause = $exception instanceof ReflectionException ? $exception : ($exception->getPrevious() ?? $exception);
        $memoryRejected = $cause instanceof InvalidArgumentException;
    }

    image_test_assert($memoryRejected, 'Conservative GD memory preflight did not reject an unsafe memory budget.');

    $normalMemoryProcessor = new ImageProcessor([
        'output_max_edge' => 2400,
        'memory_limit_bytes' => 128 * 1024 * 1024,
    ]);
    $memoryCheck->invoke($normalMemoryProcessor, [
        'width' => 2400,
        'height' => 2400,
    ]);

    fwrite(STDOUT, "Image processor fixtures passed (GD " . ($processor->canReencode($inspected) ? 're-encode enabled' : 'safe fallback') . ").\n");
} finally {
    remove_image_test_directory($temporaryDirectory);
}
