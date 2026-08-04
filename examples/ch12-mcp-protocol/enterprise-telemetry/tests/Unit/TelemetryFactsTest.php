<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Unit;

use AgenticAi\Ch12\EnterpriseTelemetry\Billing;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryFacts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The record and its JSON dump — the tool's second content part, and a
 * cross-language contract: the same bytes come off the TypeScript, Python and
 * PHP servers.
 */
final class TelemetryFactsTest extends TestCase
{
    private const string NOW = '2026-01-15T09:30:00Z';

    #[Test]
    public function it_serialises_the_wire_field_names_in_the_typescript_order(): void
    {
        $json = $this->facts(new Billing(9_800, 'USD'))->toPrettyJson();

        self::assertSame(
            <<<'JSON'
            {
              "customerId": "CUST-12345",
              "plan": "Enterprise",
              "activeSeats": 142,
              "lastSeenAt": "2026-01-15T09:30:00Z",
              "billing": {
                "mrr": 9800,
                "currency": "USD"
              }
            }
            JSON,
            $json,
        );
    }

    #[Test]
    public function it_omits_billing_entirely_when_it_was_not_requested(): void
    {
        $json = $this->facts(null)->toPrettyJson();

        self::assertStringNotContainsString('billing', $json);
        self::assertArrayNotHasKey('billing', (array) json_decode($json, true, 512, \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function it_indents_with_two_spaces_like_json_stringify(): void
    {
        // PHP's JSON_PRETTY_PRINT uses four; `JSON.stringify(data, null, 2)` uses two.
        self::assertStringContainsString("\n  \"customerId\"", $this->facts(null)->toPrettyJson());
    }

    #[Test]
    public function billing_serialises_as_mrr_and_currency(): void
    {
        self::assertSame(
            ['mrr' => 9_800, 'currency' => 'USD'],
            (new Billing(9_800, 'USD'))->jsonSerialize(),
        );
    }

    private function facts(?Billing $billing): TelemetryFacts
    {
        return new TelemetryFacts(
            customerId: 'CUST-12345',
            plan: 'Enterprise',
            activeSeats: 142,
            lastSeenAt: self::NOW,
            billing: $billing,
        );
    }
}
