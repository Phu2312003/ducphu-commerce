<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;

function env_debug_enabled(array $envCandidates): bool
{
    foreach ($envCandidates as $envPath) {
        if (!is_file($envPath)) {
            continue;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            continue;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $trimmed, 2);

            if (trim($name) !== 'APP_DEBUG') {
                continue;
            }

            return in_array(strtolower(trim($value, " \t\n\r\0\x0B\"'")), ['1', 'true', '(true)', 'yes', 'on'], true);
        }
    }

    return false;
}

function env_value_from_files(array $envCandidates, string $target, string $default = ''): string
{
    foreach ($envCandidates as $envPath) {
        if (!is_file($envPath)) {
            continue;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            continue;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $trimmed, 2);

            if (trim($name) === $target) {
                return trim($value, " \t\n\r\0\x0B\"'");
            }
        }
    }

    return $default;
}

function apply_boot_cors_headers(array $envCandidates): void
{
    $configured = env_value_from_files($envCandidates, 'CORS_ORIGIN', 'http://localhost:5173');
    $requestOrigin = rtrim(trim((string) ($_SERVER['HTTP_ORIGIN'] ?? '')), '/');
    $allowedOrigins = array_values(array_filter(array_map(
        static fn (string $origin): string => rtrim(trim($origin), '/'),
        explode(',', $configured)
    )));

    if ($configured === '*') {
        header('Access-Control-Allow-Origin: *');
    } elseif ($requestOrigin !== '' && in_array($requestOrigin, $allowedOrigins, true)) {
        header('Access-Control-Allow-Origin: ' . $requestOrigin);
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Idempotency-Key');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
}

function send_boot_error(Throwable $exception, bool $debug, array $envCandidates): never
{
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    apply_boot_cors_headers($envCandidates);

    echo json_encode([
        'success' => false,
        'message' => $debug ? $exception->getMessage() : 'Server error.',
        'errors' => $debug ? [
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => explode("\n", $exception->getTraceAsString()),
        ] : [],
    ], JSON_UNESCAPED_SLASHES);

    exit;
}

$envCandidates = [
    dirname(__DIR__) . '/.env',
    __DIR__ . '/app-backend/.env',
];

try {
    $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $spaEntry = __DIR__ . '/index.html';

    if (in_array($requestMethod, ['GET', 'HEAD'], true)
        && ($requestPath === '/' || $requestPath === '')
        && is_file($spaEntry)) {
        header('Content-Type: text/html; charset=utf-8');

        if ($requestMethod === 'GET') {
            readfile($spaEntry);
        }

        exit;
    }

    $bootstrapCandidates = [
        dirname(__DIR__) . '/bootstrap/app.php',
        __DIR__ . '/app-backend/bootstrap/app.php',
    ];

    $bootstrapPath = null;

    foreach ($bootstrapCandidates as $candidate) {
        if (is_file($candidate)) {
            $bootstrapPath = $candidate;
            break;
        }
    }

    if ($bootstrapPath === null) {
        throw new RuntimeException('Backend bootstrap file was not found.');
    }

    $router = require $bootstrapPath;

    if ($requestMethod === 'OPTIONS') {
        Response::noContent();
    }

    $request = Request::capture();
    $router->dispatch($request);
} catch (Throwable $exception) {
    $debug = env_debug_enabled($envCandidates);

    if (class_exists(Response::class, false) && function_exists('config')) {
        Response::error(
            $debug ? $exception->getMessage() : 'Server error.',
            500,
            $debug ? [
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => explode("\n", $exception->getTraceAsString()),
            ] : []
        );
    }

    send_boot_error($exception, $debug, $envCandidates);
}
