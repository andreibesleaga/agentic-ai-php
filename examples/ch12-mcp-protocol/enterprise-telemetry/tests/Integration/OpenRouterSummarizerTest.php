<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Integration;

use AgenticAi\Ch12\EnterpriseTelemetry\Billing;
use AgenticAi\Ch12\EnterpriseTelemetry\OpenRouterSummarizer;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryFacts;
use AgenticAi\Ch12\EnterpriseTelemetry\TemplateSummarizer;
use OpenAI\Resources\Chat;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Testing\ClientFake;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The live arm of the LLM seam, run offline.
 *
 * `openai-php/client` ships a `ClientFake`, so the real `summarize()` code runs
 * — prompt building, response reading, and above all arm 3: a key that is set
 * but a call that fails must produce output byte-identical to the keyless run,
 * because an MCP tool call may not fail over a flaky network.
 *
 * `CreateResponse::fake()` is the SDK's own helper and the only way to build
 * one, so PHPMD's static-access rule is suppressed here.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class OpenRouterSummarizerTest extends TestCase
{
    private const string LIVE_SENTENCE = 'CUST-12345 runs 142 Enterprise seats and bills 9800 USD monthly.';

    #[Test]
    public function it_returns_the_models_sentence(): void
    {
        $summarizer = $this->summarizer(new ClientFake([$this->reply(self::LIVE_SENTENCE)]));

        self::assertSame(self::LIVE_SENTENCE, $summarizer->summarize($this->facts()));
    }

    #[Test]
    public function it_trims_the_models_sentence(): void
    {
        $summarizer = $this->summarizer(new ClientFake([$this->reply("  spaced out.\n")]));

        self::assertSame('spaced out.', $summarizer->summarize($this->facts()));
    }

    #[Test]
    public function it_falls_back_to_the_template_when_the_provider_throws(): void
    {
        $summarizer = $this->summarizer(new ClientFake([new \RuntimeException('429 rate limited')]));

        self::assertSame($this->templateSentence(), $summarizer->summarize($this->facts()));
    }

    #[Test]
    public function it_falls_back_to_the_template_when_the_model_answers_with_nothing(): void
    {
        $summarizer = $this->summarizer(new ClientFake([$this->reply('   ')]));

        self::assertSame($this->templateSentence(), $summarizer->summarize($this->facts()));
    }

    #[Test]
    public function it_sends_the_typescript_prompt_and_model(): void
    {
        $client = new ClientFake([$this->reply('ok')]);

        $this->summarizer($client)->summarize($this->facts());

        $client->assertSent(Chat::class, function (string $method, array $parameters): bool {
            self::assertSame('create', $method);
            self::assertSame(OpenRouterSummarizer::DEFAULT_MODEL, $parameters['model']);
            self::assertSame(80, $parameters['max_tokens']);
            self::assertSame(
                "Write one short factual sentence summarising this customer's telemetry. "
                . 'Customer ID: CUST-12345. Plan: Enterprise. Active seats: 142. '
                . 'Last seen: 2026-01-15T09:30:00Z. Billing: 9800 USD MRR. No preamble, no quotes.',
                $parameters['messages'][0]['content'],
            );

            return true;
        });
    }

    #[Test]
    public function the_prompt_drops_the_billing_clause_when_billing_was_not_requested(): void
    {
        $withoutBilling = new TelemetryFacts('CUST-12345', 'Enterprise', 142, '2026-01-15T09:30:00Z');

        self::assertStringNotContainsString('Billing:', OpenRouterSummarizer::buildPrompt($withoutBilling));
    }

    private function summarizer(ClientFake $client): OpenRouterSummarizer
    {
        return new OpenRouterSummarizer($client, new TemplateSummarizer());
    }

    private function reply(string $content): CreateResponse
    {
        return CreateResponse::fake(['choices' => [['message' => ['content' => $content]]]]);
    }

    private function templateSentence(): string
    {
        return (new TemplateSummarizer())->summarize($this->facts());
    }

    private function facts(): TelemetryFacts
    {
        return new TelemetryFacts(
            'CUST-12345',
            'Enterprise',
            142,
            '2026-01-15T09:30:00Z',
            new Billing(9_800, 'USD'),
        );
    }
}
