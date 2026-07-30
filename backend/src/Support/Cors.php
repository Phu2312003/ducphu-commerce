<?php

declare(strict_types=1);

namespace App\Support;

final class Cors
{
    public static function configuredOrigins(string $configured): array
    {
        $origins = array_map(
            static fn (string $origin): string => rtrim(trim($origin), '/'),
            explode(',', $configured)
        );

        return array_values(array_unique(array_filter(
            $origins,
            static fn (string $origin): bool => $origin !== ''
        )));
    }

    public static function allowedOrigin(string $configured, ?string $requestOrigin): ?string
    {
        $configured = trim($configured);

        if ($configured === '*') {
            return '*';
        }

        $requestOrigin = rtrim(trim((string) $requestOrigin), '/');

        if ($requestOrigin === '') {
            return null;
        }

        foreach (self::configuredOrigins($configured) as $allowedOrigin) {
            if (strcasecmp($requestOrigin, $allowedOrigin) === 0) {
                return $requestOrigin;
            }
        }

        return null;
    }
}
