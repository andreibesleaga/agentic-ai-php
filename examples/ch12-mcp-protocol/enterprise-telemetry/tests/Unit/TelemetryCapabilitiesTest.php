<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Unit;

use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryCapabilities;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FailingSummarizer;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FixedClock;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\TelemetryFixture;
use Mcp\Schema\Content\TextContent;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';
require_once __DIR__ . '/../Support/FrameRecorder.php';
require_once __DIR__ . '/../Support/FailingSummarizer.php';
require_once __DIR__ . '/../Support/TelemetryFixture.php';

/**
 * The tool body on its own — the parts a protocol round-trip cannot inspect
 * cheaply: the two content parts, the diagnostic line, and the in-band error
 * branch reached by injecting a summariser that throws.
 */
final class TelemetryCapabilitiesTest extends TestCase
{
    #[Test]
    public function it_returns_the_summary_then_the_json_dump(): void
    {
        $result = $this->fixture()->capabilities()
            ->fetchCustomerTelemetry(TelemetryFixture::CUSTOMER_ID, true);

        self::assertFalse($result->isError);
        self::assertCount(2, $result->content);

        [$summary, $payload] = $result->content;
        self::assertInstanceOf(TextContent::class, $summary);
        self::assertInstanceOf(TextContent::class, $payload);
        self::assertSame(
            'Customer CUST-12345 is on the Enterprise plan with 142 active seats.',
            $summary->text,
        );

        $decoded = json_decode((string) $payload->text, true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(
            [
                'customerId' => TelemetryFixture::CUSTOMER_ID,
                'plan' => 'Enterprise',
                'activeSeats' => 142,
                'lastSeenAt' => FixedClock::NOW,
                'billing' => ['mrr' => 9_800, 'currency' => 'USD'],
            ],
            $decoded,
        );
    }

    #[Test]
    public function it_drops_billing_from_the_payload_when_include_billing_is_false(): void
    {
        $result = $this->fixture()->capabilities()
            ->fetchCustomerTelemetry(TelemetryFixture::CUSTOMER_ID, false);

        $payload = $result->content[1];
        self::assertInstanceOf(TextContent::class, $payload);
        self::assertArrayNotHasKey(
            'billing',
            (array) json_decode((string) $payload->text, true, 512, \JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function it_logs_the_start_of_every_fetch_to_diagnostics(): void
    {
        $fixture = $this->fixture();
        $fixture->capabilities()->fetchCustomerTelemetry(TelemetryFixture::CUSTOMER_ID, false);

        self::assertSame("[telemetry] fetch start customerId=CUST-12345\n", $fixture->diagnostics());
    }

    #[Test]
    public function it_reports_a_failure_as_a_tool_call_exception(): void
    {
        $capabilities = $this->fixture(new FailingSummarizer())->capabilities();

        // ToolCallException specifically: the SDK turns *that* type into
        // `isError: true`, and anything else into a protocol-level error.
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Error: ' . FailingSummarizer::MESSAGE);

        $capabilities->fetchCustomerTelemetry(TelemetryFixture::CUSTOMER_ID, true);
    }

    #[Test]
    public function the_tool_contract_matches_the_typescript_original(): void
    {
        self::assertSame('fetch_customer_telemetry', TelemetryCapabilities::TOOL_NAME);
        self::assertSame(
            'Retrieve real-time telemetry and (optionally) billing for a Customer ID.',
            TelemetryCapabilities::TOOL_DESCRIPTION,
        );
        self::assertSame(5, TelemetryCapabilities::MIN_CUSTOMER_ID_LENGTH);
    }

    private function fixture(?FailingSummarizer $summarizer = null): TelemetryFixture
    {
        return new TelemetryFixture($summarizer);
    }
}
