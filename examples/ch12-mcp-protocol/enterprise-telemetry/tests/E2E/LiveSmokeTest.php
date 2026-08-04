<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\E2E;

use AgenticAi\Ch12\EnterpriseTelemetry\EnvClock;
use AgenticAi\Ch12\EnterpriseTelemetry\SummarizerFactory;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryCapabilities;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryDemo;
use AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support\FixedClock;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';

/**
 * The same stdio round-trip, but with a real OpenRouter key forwarded to the
 * spawned server, so the first content part comes from a model.
 *
 * Excluded by default (`phpunit.xml` excludes the `live` group). Run it with:
 *
 *     OPENROUTER_API_KEY=… php vendor/bin/phpunit --group live --testsuite ch12
 *
 * Shape only: the assertion is "not the offline template", never a particular
 * sentence — a model's exact wording is not a contract.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private const string TEMPLATE_SENTENCE =
        'Customer CUST-12345 is on the Enterprise plan with 142 active seats.';

    #[Test]
    public function the_summary_is_model_generated_when_a_key_is_forwarded(): void
    {
        $result = $this->liveFetch($this->apiKeyOrSkip());

        self::assertFalse($result->isError);
        self::assertCount(2, $result->content);

        $summary = $result->content[0];
        self::assertInstanceOf(TextContent::class, $summary);
        self::assertNotSame('', trim((string) $summary->text));
        self::assertNotSame(self::TEMPLATE_SENTENCE, $summary->text, 'the live LLM path did not execute');
    }

    private function apiKeyOrSkip(): string
    {
        $apiKey = getenv(SummarizerFactory::API_KEY_ENV_VAR);
        if (!is_string($apiKey) || $apiKey === '') {
            self::markTestSkipped('Set OPENROUTER_API_KEY to run this live smoke test.');
        }

        return $apiKey;
    }

    private function liveFetch(string $apiKey): CallToolResult
    {
        $client = TelemetryDemo::client();
        $client->connect(TelemetryDemo::transport(TelemetryDemo::childEnvironment([
            SummarizerFactory::API_KEY_ENV_VAR => $apiKey,
            EnvClock::FAKE_NOW_ENV_VAR => FixedClock::NOW,
        ])));

        try {
            return $client->callTool(
                TelemetryCapabilities::TOOL_NAME,
                ['customerId' => TelemetryDemo::DEFAULT_CUSTOMER_ID, 'includeBilling' => true],
            );
        } finally {
            $client->disconnect();
        }
    }
}
