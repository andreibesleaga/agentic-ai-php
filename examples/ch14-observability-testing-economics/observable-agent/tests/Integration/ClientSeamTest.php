<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Integration;

use AgenticAi\Ch14\ObservableAgent\ClientFactory;
use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Loop\OfflineAgentClient;
use AgenticAi\Ch14\ObservableAgent\Loop\OpenRouterAgentClient;
use AgenticAi\Ch14\ObservableAgent\Verification\AnthropicVerifierClient;
use AgenticAi\Ch14\ObservableAgent\Verification\OfflineVerifierClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The two-client split, asserted rather than asserted-about.
 *
 * §14.6.2's Byzantine argument only holds if the loop and the verifier really
 * do not share a failure mode. In this port that is enforced by the type
 * system — the two interfaces are unrelated — but the *wiring* is where it
 * could still be quietly undone, so the wiring gets its own test.
 */
final class ClientSeamTest extends TestCase
{
    #[Test]
    public function both_lanes_go_offline_when_there_is_no_key(): void
    {
        $this->withKey(false, static function (): void {
            $factory = new ClientFactory();

            self::assertInstanceOf(OfflineAgentClient::class, $factory->agentClient());
            self::assertInstanceOf(OfflineVerifierClient::class, $factory->verifierClient());
        });
    }

    #[Test]
    public function both_lanes_go_live_when_a_key_is_present(): void
    {
        $this->withKey('sk-or-test', static function (): void {
            $factory = new ClientFactory();

            self::assertInstanceOf(OpenRouterAgentClient::class, $factory->agentClient());
            self::assertInstanceOf(AnthropicVerifierClient::class, $factory->verifierClient());
        });
    }

    #[Test]
    public function the_two_live_clients_share_no_type(): void
    {
        $this->withKey('sk-or-test', static function (): void {
            $factory = new ClientFactory();
            $loop = $factory->agentClient();
            $verifier = $factory->verifierClient();

            // Not "different model ids on one client" — different objects,
            // different interfaces, different HTTP stacks underneath.
            self::assertNotInstanceOf($loop::class, $verifier);
            self::assertNotInstanceOf($verifier::class, $loop);
        });
    }

    #[Test]
    public function an_empty_key_counts_as_no_key(): void
    {
        $this->withKey('', static function (): void {
            self::assertInstanceOf(OfflineAgentClient::class, (new ClientFactory())->agentClient());
        });
    }

    #[Test]
    public function the_two_base_urls_differ_by_exactly_the_version_segment(): void
    {
        // The Anthropic SDK shape appends its own `/v1/messages`, so the
        // verifier's base URL deliberately stops at `/api`. Getting this wrong
        // produces a 404 that looks like a model problem.
        self::assertSame('https://openrouter.ai/api/v1', Config::OPENROUTER_BASE_URL);
        self::assertSame('https://openrouter.ai/api', Config::OPENROUTER_ANTHROPIC_BASE_URL);
    }

    #[Test]
    public function the_model_trio_is_env_overridable_with_the_documented_defaults(): void
    {
        $config = new Config();

        self::assertSame('~google/gemini-flash-latest', $config->primaryModel());
        self::assertSame('~anthropic/claude-haiku-latest', $config->smallModel());
        self::assertSame('~openai/gpt-mini-latest', $config->verifierModel());

        putenv('OPENROUTER_MODEL_PRIMARY=vendor/other-model');

        try {
            self::assertSame('vendor/other-model', $config->primaryModel());
        } finally {
            putenv('OPENROUTER_MODEL_PRIMARY');
        }
    }

    /** Run `$body` with OPENROUTER_API_KEY set to `$key`, or unset when `false`. */
    private function withKey(string|false $key, callable $body): void
    {
        $previous = getenv('OPENROUTER_API_KEY');
        $key === false ? putenv('OPENROUTER_API_KEY') : putenv("OPENROUTER_API_KEY={$key}");

        try {
            $body();
        } finally {
            $previous === false ? putenv('OPENROUTER_API_KEY') : putenv("OPENROUTER_API_KEY={$previous}");
        }
    }
}
