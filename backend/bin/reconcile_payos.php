<?php

declare(strict_types=1);

use App\Services\PaymentService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$basePath = dirname(__DIR__);
$storagePath = $basePath . DIRECTORY_SEPARATOR . 'storage';

if (!is_dir($storagePath) && !mkdir($storagePath, 0750, true) && !is_dir($storagePath)) {
    fwrite(STDERR, "Cannot create storage directory.\n");
    exit(1);
}

$lockHandle = fopen($storagePath . DIRECTORY_SEPARATOR . 'payos-reconcile.lock', 'c');

if ($lockHandle === false) {
    fwrite(STDERR, "Cannot open reconciliation lock.\n");
    exit(1);
}

if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fwrite(STDOUT, "PayOS reconciliation is already running.\n");
    fclose($lockHandle);
    exit(0);
}

try {
    require $basePath . '/bootstrap/app.php';

    $timeoutMinutes = max(5, min((int) env('PAYOS_EXPIRE_MINUTES', 30), 1440));
    $limit = max(1, min((int) env('PAYOS_RECONCILE_LIMIT', 10), 100));
    $summary = (new PaymentService())->reconcileStalePayosPayments($timeoutMinutes, $limit);

    fwrite(STDOUT, json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
} catch (Throwable $exception) {
    error_log('PayOS reconciliation failed: ' . $exception->getMessage());
    fwrite(STDERR, "PayOS reconciliation failed. Check the PHP error log.\n");
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
