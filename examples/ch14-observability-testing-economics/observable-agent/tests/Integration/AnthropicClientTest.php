<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Integration;

use AgenticAi\Ch14\ObservableAgent\Verification\AnthropicClient;
use AgenticAi\Ch14\ObservableAgent\Verification\AnthropicVerifierClient;
use AgenticAi\Ch14\ObservableAgent\Verification\OfflineVerifierClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\MockedAnthropic;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The vendored Anthropic micro-client, against a Guzzle mock handler — a real
 * adapter over a fake socket, no network.
 *
 * This is the only place the Anthropic wire format is asserted, and it is
 * worth asserting: the request shape and the `/api` + `/v1/messages` path
 * arithmetic are the two things most likely to be got wrong, and both fail in
 * ways that look like a model problem rather than a plumbing one.
 */
final class AnthropicClientTest extends TestCase
{
    #[Test]
    public function it_posts_the_anthropic_messages_shape_to_the_openrouter_path(): void
    {
        $mock = new MockedAnthropic([new Response(200, [], $this->body('PASS'))]);

        $mock->client->message('openai/gpt-4o-mini', 'Goal: x');

        $request = $mock->firstRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://openrouter.ai/api/v1/messages', (string) $request->getUri());
        self::assertSame('2023-06-01', $request->getHeaderLine('anthropic-version'));
        self::assertSame('Bearer sk-or-test', $request->getHeaderLine('authorization'));
        self::assertSame('sk-or-test', $request->getHeaderLine('x-api-key'));
    }

    #[Test]
    public function it_sends_the_model_and_the_prompt_as_a_single_user_message(): void
    {
        $mock = new MockedAnthropic([new Response(200, [], $this->body('PASS'))]);

        $mock->client->message('openai/gpt-4o-mini', 'grade this');

        $payload = json_decode((string) $mock->firstRequest()->getBody(), true);
        self::assertIsArray($payload);
        self::assertSame('openai/gpt-4o-mini', $payload['model']);
        self::assertSame(AnthropicClient::MAX_TOKENS, $payload['max_tokens']);
        self::assertSame([['role' => 'user', 'content' => 'grade this']], $payload['messages']);
    }

    #[Test]
    public function it_returns_the_first_text_block(): void
    {
        $mock = new MockedAnthropic([new Response(200, [], $this->body('REJECT: wrong'))]);

        self::assertSame('REJECT: wrong', $mock->client->message('m', 'p'));
    }

    #[Test]
    public function it_skips_non_text_blocks(): void
    {
        $body = (string) json_encode(['content' => [
            ['type' => 'thinking', 'thinking' => 'hmm'],
            ['type' => 'text', 'text' => 'PASS'],
        ]]);
        $mock = new MockedAnthropic([new Response(200, [], $body)]);

        self::assertSame('PASS', $mock->client->message('m', 'p'));
    }

    #[Test]
    public function a_reply_with_no_text_block_is_an_empty_string(): void
    {
        $mock = new MockedAnthropic([new Response(200, [], (string) json_encode(['content' => []]))]);

        // Which the verifier then reads as reason='empty' — a deterministic
        // reject rather than a crash.
        self::assertSame('', $mock->client->message('m', 'p'));
    }

    #[Test]
    public function a_reply_with_no_content_key_is_an_empty_string(): void
    {
        $mock = new MockedAnthropic([new Response(200, [], '{}')]);

        self::assertSame('', $mock->client->message('m', 'p'));
    }

    #[Test]
    public function a_non_2xx_reply_raises(): void
    {
        $mock = new MockedAnthropic([new Response(429, [], 'rate limited')]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('HTTP 429');

        $mock->client->message('m', 'p');
    }

    #[Test]
    public function the_verifier_lane_degrades_to_the_offline_reply_when_the_transport_fails(): void
    {
        // Third arm of the seam: a verifier that crashes is worse than one
        // that is absent, because it takes the run down with it.
        $mock = new MockedAnthropic([new \RuntimeException('connection reset')]);
        $lane = new AnthropicVerifierClient($mock->client, new OfflineVerifierClient());

        self::assertSame(OfflineVerifierClient::REPLY, $lane->judge('m', 'p'));
    }

    #[Test]
    public function the_verifier_lane_degrades_on_a_provider_error_status_too(): void
    {
        $mock = new MockedAnthropic([new Response(500, [], 'boom')]);
        $lane = new AnthropicVerifierClient($mock->client, new OfflineVerifierClient());

        self::assertSame(OfflineVerifierClient::REPLY, $lane->judge('m', 'p'));
    }

    #[Test]
    public function the_verifier_lane_passes_a_successful_reply_through_untouched(): void
    {
        $mock = new MockedAnthropic([new Response(200, [], $this->body('REJECT: nope'))]);
        $lane = new AnthropicVerifierClient($mock->client, new OfflineVerifierClient());

        self::assertSame('REJECT: nope', $lane->judge('m', 'p'));
    }

    private function body(string $text): string
    {
        return (string) json_encode(['content' => [['type' => 'text', 'text' => $text]]]);
    }
}
