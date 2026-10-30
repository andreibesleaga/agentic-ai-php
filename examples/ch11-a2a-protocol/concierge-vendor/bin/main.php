<?php

declare(strict_types=1);

/**
 * One-command offline demo: boot a Vendor on an OS-assigned port, run the
 * Concierge against it, shut the Vendor down.
 *
 *   php bin/main.php
 *   php bin/main.php SKU-99
 *
 * The TypeScript original expects two terminals (`npm run vendor`,
 * `npm run concierge`); both of those are still here as bin/vendor.php and
 * bin/concierge.php. This entry point exists so the repo-standard
 * `php bin/main.php` runs the whole A2A round trip and exits 0 with no keys,
 * no fixed port, and nothing left listening.
 */

require __DIR__ . '/bootstrap.php';

use AgenticAi\Ch11\ConciergeVendor\BearerAuth;
use AgenticAi\Ch11\ConciergeVendor\ConciergeClient;
use AgenticAi\Ch11\ConciergeVendor\Exception\ConciergeVendorException;
use AgenticAi\Ch11\ConciergeVendor\VendorProcess;
use GuzzleHttp\Client;

$productId = $argv[1] ?? ConciergeClient::DEFAULT_PRODUCT_ID;

$bearer = getenv('VENDOR_BEARER_TOKEN');
$bearer = $bearer === false || $bearer === '' ? BearerAuth::DEFAULT_TOKEN : $bearer;

$log = static function (string $line): void {
    echo $line, "\n";
};

$vendor = VendorProcess::start($bearer);
echo "Vendor agent listening on {$vendor->baseUrl()}\n";
echo "Agent Card: {$vendor->agentCardUrl()}\n\n";

$apiKey = getenv('OPENROUTER_API_KEY');
// Same rule as Llm::fromEnvironment(): an empty key means offline.
$mode = $apiKey === false || $apiKey === '' ? 'offline template' : 'LIVE via OpenRouter';
echo "(artifact text: {$mode})\n\n";

try {
    $result = (new ConciergeClient($vendor->baseUrl(), $bearer, new Client(), $log))->run($productId);
} catch (ConciergeVendorException $e) {
    // exit() skips `finally`, so the server is stopped on both paths by hand.
    $vendor->stop();
    fwrite(STDERR, 'Concierge failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$vendor->stop();

echo "\nDone. Task {$result->taskId} reached terminal state.\n";
echo 'Observed states: ' . implode(' → ', $result->observedStates) . "\n";

exit(0);
