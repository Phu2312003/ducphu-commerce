<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class ProductionConfigGuard
{
    private const MINIMUM_JWT_SECRET_BYTES = 32;

    public static function assertSafe(array $config): void
    {
        if (strtolower(trim((string) ($config['env'] ?? 'local'))) !== 'production') {
            return;
        }

        $errors = [];

        if ((bool) ($config['debug'] ?? false)) {
            $errors[] = 'APP_DEBUG must be false.';
        }

        $jwtSecret = trim((string) ($config['jwt_secret'] ?? ''));

        if (strlen($jwtSecret) < self::MINIMUM_JWT_SECRET_BYTES) {
            $errors[] = sprintf(
                'JWT_SECRET must contain at least %d bytes.',
                self::MINIMUM_JWT_SECRET_BYTES
            );
        } elseif (self::looksLikePlaceholder($jwtSecret)) {
            $errors[] = 'JWT_SECRET must not contain a placeholder value.';
        }

        $corsOrigin = trim((string) ($config['cors_origin'] ?? ''));

        if ($corsOrigin === '' || $corsOrigin === '*') {
            $errors[] = 'CORS_ORIGIN must explicitly list the trusted HTTPS frontend origin.';
        } else {
            $configuredOrigins = Cors::configuredOrigins($corsOrigin);

            if ($configuredOrigins === []) {
                $errors[] = 'CORS_ORIGIN must contain at least one trusted HTTPS frontend origin.';
            }

            foreach ($configuredOrigins as $origin) {
                if (!self::isProductionUrl($origin)) {
                    $errors[] = sprintf('CORS_ORIGIN contains an unsafe production origin: %s.', $origin);
                }
            }
        }

        foreach (['url' => 'APP_URL', 'frontend_url' => 'FRONTEND_URL'] as $key => $label) {
            $url = trim((string) ($config[$key] ?? ''));

            if (!self::isProductionUrl($url) || self::looksLikePlaceholder($url)) {
                $errors[] = sprintf('%s must be a non-placeholder HTTPS URL.', $label);
            }
        }

        if ((int) ($config['jwt_ttl'] ?? 0) <= 0) {
            $errors[] = 'JWT_TTL must be greater than zero.';
        }

        if ($errors !== []) {
            throw new RuntimeException(
                'Unsafe production configuration: ' . implode(' ', array_values(array_unique($errors)))
            );
        }
    }

    private static function isProductionUrl(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return strtolower((string) parse_url($value, PHP_URL_SCHEME)) === 'https'
            && trim((string) parse_url($value, PHP_URL_HOST)) !== '';
    }

    private static function looksLikePlaceholder(string $value): bool
    {
        return preg_match(
            '/(?:change[\s_-]*me|replace[\s_-]*me|local[\s_-]*development|development[\s_-]*only|dev[\s_-]*secret|your[\s_.-]|example(?:\.com|\.test)?|placeholder|localhost)/i',
            $value
        ) === 1;
    }
}
