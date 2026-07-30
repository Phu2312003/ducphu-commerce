<?php

declare(strict_types=1);

namespace App\Support;

final class RateLimiter
{
    public static function attempt(string $bucket, int $maxAttempts, int $decaySeconds): bool
    {
        if (!env('RATE_LIMIT_ENABLED', true)) {
            return true;
        }

        $now = time();
        $directory = base_path('storage/rate-limit');

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            return true;
        }

        $key = hash('sha256', $bucket . '|' . self::ipAddress());
        $file = $directory . DIRECTORY_SEPARATOR . $key . '.json';
        $handle = fopen($file, 'c+');

        if ($handle === false || !flock($handle, LOCK_EX)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            return true;
        }

        rewind($handle);
        $decoded = json_decode((string) stream_get_contents($handle), true);
        $timestamps = is_array($decoded) ? $decoded : [];

        $timestamps = array_values(array_filter(
            $timestamps,
            static fn (mixed $timestamp): bool => is_int($timestamp) && $timestamp > ($now - $decaySeconds)
        ));

        if (count($timestamps) >= $maxAttempts) {
            flock($handle, LOCK_UN);
            fclose($handle);
            return false;
        }

        $timestamps[] = $now;
        $encoded = json_encode($timestamps, JSON_THROW_ON_ERROR);
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, $encoded);
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return true;
    }

    private static function ipAddress(): string
    {
        $remoteAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        if (filter_var($remoteAddress, FILTER_VALIDATE_IP) !== false) {
            return $remoteAddress;
        }

        return '127.0.0.1';
    }
}
