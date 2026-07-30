<?php

declare(strict_types=1);

$unitTests = [
    'security_validation_test.php',
    'business_integrity_test.php',
    'last_active_admin_test.php',
    'image_reference_test.php',
    'image_processor_test.php',
    'media_library_test.php',
    'payos_signature_test.php',
    'product_gallery_transaction_test.php',
];
$integrationTests = [
    'product_gallery_integration_test.php',
    'payos_repository_integration_test.php',
];
$temporaryRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'test-tmp';

if (!is_dir($temporaryRoot) && !mkdir($temporaryRoot, 0700, true) && !is_dir($temporaryRoot)) {
    fwrite(STDERR, "Could not create the backend test temporary directory.\n");
    exit(1);
}

foreach (['TMP', 'TEMP', 'TMPDIR'] as $temporaryEnvironmentKey) {
    putenv($temporaryEnvironmentKey . '=' . $temporaryRoot);
}

register_shutdown_function(static function () use ($temporaryRoot): void {
    if (is_dir($temporaryRoot)) {
        @rmdir($temporaryRoot);
    }
});

$runIntegration = in_array(
    strtolower(trim((string) getenv('RUN_INTEGRATION_TESTS'))),
    ['1', 'true', 'yes', 'on'],
    true
);
$tests = $runIntegration ? array_merge($unitTests, $integrationTests) : $unitTests;
$failures = [];
$startedAt = microtime(true);

foreach ($tests as $test) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $test;
    fwrite(STDOUT, sprintf("\n[%s] %s\n", date('H:i:s'), $test));
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path), $exitCode);

    if ($exitCode !== 0) {
        $failures[] = $test;
    }
}

if (!$runIntegration) {
    fwrite(
        STDOUT,
        "\nIntegration tests skipped. Set RUN_INTEGRATION_TESTS=1 with an isolated test database to include them.\n"
    );
}

$duration = number_format(microtime(true) - $startedAt, 2);

if ($failures !== []) {
    fwrite(
        STDERR,
        sprintf("\n%d backend test(s) failed in %ss: %s\n", count($failures), $duration, implode(', ', $failures))
    );
    exit(1);
}

fwrite(STDOUT, sprintf("\nAll %d backend tests passed in %ss.\n", count($tests), $duration));
