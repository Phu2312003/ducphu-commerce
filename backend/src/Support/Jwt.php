<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class Jwt
{
    public static function encode(array $payload, string $secret, int $ttlSeconds): string
    {
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $now = time();
        $payload['iat'] = $now;
        $payload['exp'] = $now + $ttlSeconds;

        $segments = [
            base64_url_encode(json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
            base64_url_encode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
        ];

        $signature = hash_hmac('sha256', implode('.', $segments), $secret, true);
        $segments[] = base64_url_encode($signature);

        return implode('.', $segments);
    }

    public static function decode(string $token, string $secret): array
    {
        $segments = explode('.', $token);

        if (count($segments) !== 3) {
            throw new RuntimeException('Token JWT không hợp lệ.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $segments;
        $expected = base64_url_encode(hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $secret, true));

        if (!hash_equals($expected, $encodedSignature)) {
            throw new RuntimeException('Chữ ký JWT không hợp lệ.');
        }

        $payload = json_decode(base64_url_decode($encodedPayload), true);

        if (!is_array($payload)) {
            throw new RuntimeException('Payload JWT không hợp lệ.');
        }

        if (($payload['exp'] ?? 0) < time()) {
            throw new RuntimeException('Token đã hết hạn.');
        }

        return $payload;
    }
}
