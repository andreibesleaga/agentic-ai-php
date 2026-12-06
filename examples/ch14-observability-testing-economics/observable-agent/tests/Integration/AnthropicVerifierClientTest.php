<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Integration;

use AgenticAi\Ch14\ObservableAgent\Verification\AnthropicVerifierClient;
use AgenticAi\Ch14\ObservableAgent\Verification\OfflineVerifierClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\MockedAnthropic;
use Anthropic\Core\Exceptions\RateLimitException;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The verifier lane — official `anthropic-ai/sdk` over a Guzzle mock handler.
 * A real adapter over a fake socket, no network.
 *
 * This is the only place the Anthropic wire format is asserted, and it is
 * still worth asserting even though the SDK now builds the request: the
 * `/api` + `/v1/messages` path arithmetic and the credential headers are
 * *this example's* configuration, not the SDK's defaults, and both fail in
 * ways that look like a model problem rather than a plumbing one.
 */
final class AnthropicVerifierClientTest extends TestCase
{
    #[Test]
    public function it_posts_the_anthropic_messages_shape_to_the_openrouter_path(): void
    {
        $mock = new MockedAnthropic([MockedAnthropic::reply('PASS')]);

        $mock->lane->judge('~openai/gpt-mini-latest', 'Goal: x');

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
        $mock = new MockedAnthropic([MockedAnthropic::reply('PASS')]);

        $mock->lane->judge('~openai/gpt-mini-latest', 'grade this');

        $payload = $mock->firstPayload();
        self::assertSame('~openai/gpt-mini-latest', $payload['model']);
        self::assertSame(AnthropicVerifierClient::MAX_TOKENS, $payload['max_tokens']);
        self::assertSame([['role' => 'user', 'content' => 'grade this']], $payload['messages']);
    }

    #[Test]
    public function the_verifier_output_cap_is_the_two_hundred_tokens_the_typescript_uses(): void
    {
        // A grader only ever emits `PASS` or `REJECT: <reason>`; paying for a
        // 1024-token verdict is the kind of quiet waste this chapter is about.
        self::assertSame(200, AnthropicVerifierClient::MAX_TOKENS);
    }

    #[Test]
    public function it_returns_the_first_text_block(): void
    {
        $mock = new MockedAnthropic([MockedAnthropic::reply('REJECT: wrong')]);

        self::assertSame('REJECT: wrong', $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function it_skips_non_text_blocks(): void
    {
        $mock = new MockedAnthropic([MockedAnthropic::blocks([
            ['type' => 'thinking', 'thinking' => 'hmm', 'signature' => 'sig'],
            ['type' => 'text', 'text' => 'PASS'],
        ])]);

        // The SDK hydrates these into ThinkingBlock/TextBlock, so the lane
        // picks with one `instanceof` instead of narrowing `mixed` by hand.
        self::assertSame('PASS', $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function a_reply_with_no_text_block_is_an_empty_string(): void
    {
        $mock = new MockedAnthropic([MockedAnthropic::blocks([])]);

        // Which the verifier then reads as reason='empty' — a deterministic
        // reject rather than a crash.
        self::assertSame('', $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function a_two_hundred_reply_the_sdk_cannot_hydrate_degrades_instead_of_crashing(): void
    {
        // Replaces the old "no content key is an empty string" case. The
        // vendored client read the body as an array and could shrug a missing
        // key off; the SDK hydrates a typed `Message`, and a body without
        // `content` throws when the model is read. That throw must still land
        // in the seam's third arm, or a malformed 200 would smuggle a fifth
        // failure mode past the guardrails.
        $mock = new MockedAnthropic([new Response(200, ['content-type' => 'application/json'], '{}')]);

        self::assertSame(OfflineVerifierClient::REPLY, $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function a_non_2xx_reply_raises_a_typed_sdk_exception(): void
    {
        // Replaces the old `RuntimeException('HTTP 429')` assertion: the status
        // narrowing the vendored client hand-rolled is now the SDK's job, and
        // it produces a *typed* exception per status class. Asserted on the
        // SDK directly, because the lane's job is to make sure this never
        // reaches the loop.
        $mock = new MockedAnthropic([MockedAnthropic::error(429, 'rate_limit_error', 'slow down')]);

        $this->expectException(RateLimitException::class);

        $mock->sdk->messages->create(
            maxTokens: AnthropicVerifierClient::MAX_TOKENS,
            messages: [['role' => 'user', 'content' => 'p']],
            model: 'm',
        );
    }

    #[Test]
    public function the_verifier_lane_degrades_to_the_offline_reply_when_the_transport_fails(): void
    {
        // Third arm of the seam: a verifier that crashes is worse than one
        // that is absent, because it takes the run down with it.
        $mock = new MockedAnthropic([new \RuntimeException('connection reset')]);

        self::assertSame(OfflineVerifierClient::REPLY, $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function the_verifier_lane_degrades_on_a_provider_error_status_too(): void
    {
        $mock = new MockedAnthropic([new Response(500, ['content-type' => 'application/json'], 'boom')]);

        self::assertSame(OfflineVerifierClient::REPLY, $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function the_verifier_lane_passes_a_successful_reply_through_untouched(): void
    {
        $mock = new MockedAnthropic([MockedAnthropic::reply('REJECT: nope')]);

        self::assertSame('REJECT: nope', $mock->lane->judge('m', 'p'));
    }

    #[Test]
    public function a_failed_call_is_not_retried(): void
    {
        // The SDK retries twice by default, with backoff that *sleeps*. This
        // example's subject is a wall-clock budget, so the factory turns
        // retries off: one attempt, then degrade. Asserted by counting the
        // requests that actually left the client.
        $mock = new MockedAnthropic([MockedAnthropic::error(429, 'rate_limit_error', 'slow down')]);

        $mock->lane->judge('m', 'p');

        self::assertCount(1, $mock->sent);
    }
}
