<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor\E2E;

use AgenticAi\Ch11\ConciergeVendor\ConciergeClient;
use AgenticAi\Ch11\ConciergeVendor\ConciergeResult;
use AgenticAi\Ch11\ConciergeVendor\InventoryFacts;
use AgenticAi\Ch11\ConciergeVendor\Llm;
use AgenticAi\Ch11\ConciergeVendor\VendorProcess;
use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The A2A pair with a real model behind the Vendor: a real OpenRouter call, and
 * the same call again inside a real `php -S` Vendor reached over the wire.
 *
 * Excluded by default (`phpunit.xml` excludes the `live` group). Run it with:
 *
 *     OPENROUTER_API_KEY=… php vendor/bin/phpunit --group live --testsuite ch11
 *
 * **What makes these assertions live-only.** Both keyless arms of the offline-fallback seam —
 * no key, and a key whose call throws — return {@see Llm::templateSummary()}
 * *verbatim*. So "the text is not that template" cannot be satisfied by the
 * offline fallback, by a dead key, or by a network that is down: the only way to
 * reach it is a 200 from the provider carrying words a model chose. Nothing here
 * asserts *which* words, because a model's exact wording is not a contract.
 *
 * The structured `data` Part is asserted exactly, for the opposite reason: it is
 * the half of the Artifact that must be byte-identical live or offline.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private const string API_KEY_VAR = 'OPENROUTER_API_KEY';

    /** Opaque, and only ever presented to a loopback server this test owns. */
    private const string BEARER = 'live-smoke-token';

    private const string PRODUCT_ID = 'SKU-42';

    private const string UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    #[Test]
    public function a_real_model_writes_the_inventory_sentence(): void
    {
        $this->requireApiKey();
        $facts = InventoryFacts::forProduct(self::PRODUCT_ID);

        $summary = Llm::fromEnvironment()->summarizeInventory($facts);

        self::assertNotSame('', trim($summary));
        self::assertNotSame(
            Llm::templateSummary($facts),
            $summary,
            'both keyless arms of the seam return this template verbatim, so the live call never happened',
        );
    }

    #[Test]
    public function the_whole_a2a_round_trip_carries_model_written_text(): void
    {
        $this->requireApiKey();
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is unavailable, so php -S cannot be booted');
        }

        $result = $this->roundTrip();

        self::assertSame(['working', 'completed'], $result->observedStates);
        self::assertMatchesRegularExpression(self::UUID_V4, $result->taskId);
        self::assertSame(
            [
                'productId' => self::PRODUCT_ID,
                'inStock' => InventoryFacts::IN_STOCK,
                'leadTimeDays' => InventoryFacts::LEAD_TIME_DAYS,
            ],
            $result->data(),
            'the structured Part must be identical live or offline',
        );

        $text = (string) $result->text();
        self::assertNotSame('', trim($text));
        self::assertNotSame(
            Llm::templateSummary(InventoryFacts::forProduct(self::PRODUCT_ID)),
            $text,
            'the Vendor process fell back to the template, so its live LLM path never ran',
        );
    }

    /** Boots a Vendor on an OS-assigned port, drives one task, then kills it. */
    private function roundTrip(): ConciergeResult
    {
        $vendor = VendorProcess::start(self::BEARER);

        try {
            return (new ConciergeClient($vendor->baseUrl(), self::BEARER, new Client()))
                ->run(self::PRODUCT_ID);
        } finally {
            // In `finally`, so a failed assertion still releases the port.
            $vendor->stop();
        }
    }

    private function requireApiKey(): void
    {
        $apiKey = getenv(self::API_KEY_VAR);
        if (!is_string($apiKey) || $apiKey === '') {
            self::markTestSkipped('Set OPENROUTER_API_KEY to run this live smoke test.');
        }
    }
}
