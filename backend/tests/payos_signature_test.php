<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/src/Support/helpers.php';
require BASE_PATH . '/src/Core/Autoloader.php';

\App\Core\Autoloader::register(BASE_PATH . '/src');

$reflection = new ReflectionClass(\App\Services\PaymentService::class);
$service = $reflection->newInstanceWithoutConstructor();
$signatureSource = $reflection->getMethod('payosSignatureSource');
$appendQueryParameter = $reflection->getMethod('appendQueryParameter');

$officialData = [
    'orderCode' => 123,
    'amount' => 3000,
    'description' => 'VQRIO123',
    'accountNumber' => '12345678',
    'reference' => 'TF230204212323',
    'transactionDateTime' => '2023-02-04 18:25:00',
    'currency' => 'VND',
    'paymentLinkId' => '124c33293c43417ab7879e14c8d9eb18',
    'code' => '00',
    'desc' => 'Thành công',
    'counterAccountBankId' => '',
    'counterAccountBankName' => '',
    'counterAccountName' => '',
    'counterAccountNumber' => '',
    'virtualAccountName' => '',
    'virtualAccountNumber' => '',
];
$checksumKey = '1a54716c8f0efb2744fb28b6e38b25da7f67a925d98bc1c18bd8faaecadd7675';
$expectedSignature = '412e915d2871504ed31be63c8f62a149a4410d34c4c42affc9006ef9917eaa03';
$source = $signatureSource->invoke($service, $officialData);
$actualSignature = hash_hmac('sha256', $source, $checksumKey);

if (!hash_equals($expectedSignature, $actualSignature)) {
    fwrite(STDERR, "Official payOS signature fixture failed.\n");
    exit(1);
}

$compositeSource = $signatureSource->invoke($service, [
    'object' => ['z' => 2, 'a' => 1],
    'items' => [['z' => 2, 'a' => 1]],
    'nullable' => null,
]);

if ($compositeSource !== 'items=[{"a":1,"z":2}]&nullable=&object=[object Object]') {
    fwrite(STDERR, "Composite payOS canonicalization fixture failed: {$compositeSource}\n");
    exit(1);
}

$urlWithQuery = $appendQueryParameter->invoke($service, 'https://example.com/result?cancel=true#done', 'token', 'abc123');

if ($urlWithQuery !== 'https://example.com/result?cancel=true&token=abc123#done') {
    fwrite(STDERR, "Return URL token fixture failed: {$urlWithQuery}\n");
    exit(1);
}

fwrite(STDOUT, "payOS signature and URL fixtures passed.\n");
