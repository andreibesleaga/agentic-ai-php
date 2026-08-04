<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Unit;

use AgenticAi\Ch12\EnterpriseTelemetry\Billing;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryFacts;
use AgenticAi\Ch12\EnterpriseTelemetry\TemplateSummarizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The offline sentence. It is asserted verbatim because the TypeScript suite
 * asserts it verbatim too — the offline mode of all three ports produces the
 * same first content part.
 */
final class TemplateSummarizerTest extends TestCase
{
    #[Test]
    public function it_renders_the_typescript_sentence(): void
    {
        self::assertSame(
            'Customer CUST-12345 is on the Enterprise plan with 142 active seats.',
            (new TemplateSummarizer())->summarize($this->facts()),
        );
    }

    #[Test]
    public function it_ignores_billing_and_the_timestamp(): void
    {
        $summarizer = new TemplateSummarizer();
        $withBilling = new TelemetryFacts(
            'CUST-12345',
            'Enterprise',
            142,
            '1999-12-31T23:59:59Z',
            new Billing(9_800, 'USD'),
        );

        self::assertSame($summarizer->summarize($this->facts()), $summarizer->summarize($withBilling));
    }

    private function facts(): TelemetryFacts
    {
        return new TelemetryFacts('CUST-12345', 'Enterprise', 142, '2026-01-15T09:30:00Z');
    }
}
