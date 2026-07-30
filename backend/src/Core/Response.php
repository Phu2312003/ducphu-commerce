<?php

declare(strict_types=1);

namespace App\Core;

use App\Support\Cors;

final class Response
{
    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        self::applyCorsHeaders();
        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );

        if ($encoded === false) {
            http_response_code(500);
            echo '{"success":false,"message":"Không thể mã hóa dữ liệu phản hồi.","errors":[]}';
            exit;
        }

        echo $encoded;
        exit;
    }

    public static function success(array $data = [], string $message = 'OK', int $status = 200): never
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(string $message, int $status = 422, array $errors = []): never
    {
        self::json([
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ], $status);
    }

    public static function noContent(): never
    {
        self::applyCorsHeaders();
        http_response_code(204);
        exit;
    }

    public static function applyCorsHeaders(): void
    {
        $requestOrigin = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : null;
        $allowedOrigin = Cors::allowedOrigin(
            (string) config('app.cors_origin', 'http://localhost:5173'),
            $requestOrigin
        );

        if ($allowedOrigin !== null) {
            header('Access-Control-Allow-Origin: ' . $allowedOrigin);

            if ($allowedOrigin !== '*') {
                header('Vary: Origin');
            }
        }

        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Idempotency-Key');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    }
}
