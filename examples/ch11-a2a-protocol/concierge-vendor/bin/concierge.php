<?php

declare(strict_types=1);

/**
 * Concierge client — port of the CLI bootstrap at the foot of `src/concierge.ts`.
 *
 *   php bin/concierge.php            # SKU-42 against http://127.0.0.1:8080
 *   php bin/concierge.php SKU-99
 *
 * Point it anywhere with VENDOR_BASE_URL — including at the TypeScript Vendor.
 * Start a Vendor first (see bin/vendor.php), or run bin/main.php, which boots
 * one for you.
 */

require __DIR__ . '/bootstrap.php';

use AgenticAi\Ch11\ConciergeVendor\BearerAuth;
use AgenticAi\Ch11\ConciergeVendor\ConciergeClient;
use AgenticAi\Ch11\ConciergeVendor\Exception\ConciergeVendorException;
use GuzzleHttp\Client;

$productId = $argv[1] ?? ConciergeClient::DEFAULT_PRODUCT_ID;

$port = getenv('VENDOR_PORT');
$baseUrl = getenv('VENDOR_BASE_URL');
if ($baseUrl === false || $baseUrl === '') {
    $baseUrl = 'http://127.0.0.1:' . ($port === false || $port === '' ? '8080' : $port);
}

$bearer = getenv('VENDOR_BEARER_TOKEN');
$bearer = $bearer === false || $bearer === '' ? BearerAuth::DEFAULT_TOKEN : $bearer;

$log = static function (string $line): void {
    echo $line, "\n";
};

try {
    $result = (new ConciergeClient($baseUrl, $bearer, new Client(), $log))->run($productId);
} catch (ConciergeVendorException $e) {
    fwrite(STDERR, 'Concierge failed: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "\nDone. Task {$result->taskId} reached terminal state.\n";
echo 'Observed states: ' . implode(' → ', $result->observedStates) . "\n";

exit(0);
