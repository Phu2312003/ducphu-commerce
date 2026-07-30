<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly array $headers,
        private readonly array $files,
        private array $attributes = []
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];

        if ($headers === []) {
            foreach ($_SERVER as $key => $value) {
                if (!str_starts_with((string) $key, 'HTTP_') || !is_string($value)) {
                    continue;
                }

                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr((string) $key, 5)))));
                $headers[$name] = $value;
            }
        }

        if (!isset($headers['Idempotency-Key']) && isset($_SERVER['HTTP_IDEMPOTENCY_KEY'])) {
            $headers['Idempotency-Key'] = (string) $_SERVER['HTTP_IDEMPOTENCY_KEY'];
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? $headers['Content-Type'] ?? '';
        $rawBody = file_get_contents('php://input') ?: '';
        $parsedBody = [];

        if (str_contains((string) $contentType, 'application/json')) {
            $decoded = json_decode($rawBody, true);
            $parsedBody = is_array($decoded) ? $decoded : [];
        } else {
            $parsedBody = $_POST ?: [];
        }

        return new self(
            $method,
            $uri,
            $_GET ?: [],
            $parsedBody,
            array_change_key_case($headers, CASE_LOWER),
            $_FILES ?: []
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }

        return $this->query[$key] ?? $default;
    }

    public function body(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->body;
        }

        return $this->body[$key] ?? $default;
    }

    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function header(string $name, mixed $default = null): mixed
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('authorization');

        if (!is_string($header) || !str_starts_with($header, 'Bearer ')) {
            return null;
        }

        return trim(substr($header, 7));
    }

    public function file(string $name): mixed
    {
        return $this->files[$name] ?? null;
    }

    public function files(): array
    {
        return $this->files;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }
}
