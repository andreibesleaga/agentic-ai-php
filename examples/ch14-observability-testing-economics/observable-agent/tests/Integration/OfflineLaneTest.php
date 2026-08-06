<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Integration;

use AgenticAi\Ch14\ObservableAgent\AgentFactory;
use AgenticAi\Ch14\ObservableAgent\FixedClock;
use AgenticAi\Ch14\ObservableAgent\Loop\OfflineAgentClient;
use AgenticAi\Ch14\ObservableAgent\Loop\Result;
use AgenticAi\Ch14\ObservableAgent\Tracing\ConsoleSpanExporter;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The keyless run, end to end through the real composition root — the
 * invariant that `bin/main.php` exits 0 with no credentials.
 */
final class OfflineLaneTest extends TestCase
{
    #[Test]
    public function a_keyless_run_succeeds_in_one_iteration(): void
    {
        $result = $this->keylessRun('What is 2 + 2?');

        self::assertTrue($result->ok);
        self::assertSame(1, $result->iterations());
        self::assertNotNull($result->output);
        self::assertStringContainsString('offline stub answer', $result->output);
    }

    #[Test]
    public function a_keyless_run_is_byte_identical_every_time(): void
    {
        self::assertSame($this->keylessRun('a goal')->toArray(), $this->keylessRun('a goal')->toArray());
    }

    #[Test]
    public function the_offline_stub_estimates_tokens_without_a_provider(): void
    {
        $reply = (new OfflineAgentClient())->chat('any/model', 1024, [
            ['role' => 'user', 'content' => 'abcd'],
        ]);

        // ceil(chars / 4), the same crude estimate ch03 uses. Deterministic,
        // and honest about being an estimate.
        self::assertSame(1, $reply->promptTokens);
        self::assertGreaterThan(0, $reply->completionTokens);
        self::assertSame($reply->promptTokens + $reply->completionTokens, $reply->totalTokens());
    }

    #[Test]
    public function the_offline_stub_always_emits_the_stop_token(): void
    {
        $reply = (new OfflineAgentClient())->chat('any/model', 1024, [['role' => 'user', 'content' => 'g']]);

        self::assertStringContainsString('FINAL:', $reply->content);
        self::assertStringStartsWith(OfflineAgentClient::NOTE, $reply->content);
    }

    #[Test]
    public function the_offline_stub_survives_an_empty_conversation(): void
    {
        $reply = (new OfflineAgentClient())->chat('any/model', 1024, []);

        self::assertStringContainsString('FINAL:', $reply->content);
        self::assertSame(0, $reply->promptTokens);
    }

    private function keylessRun(string $goal): Result
    {
        $previous = getenv('OPENROUTER_API_KEY');
        putenv('OPENROUTER_API_KEY');

        try {
            $clock = new FixedClock(stepMs: 1.0);

            return (new AgentFactory())->make(new Tracer($clock, new ConsoleSpanExporter(silent: true)), $clock)->run($goal);
        } finally {
            $previous === false ? putenv('OPENROUTER_API_KEY') : putenv("OPENROUTER_API_KEY={$previous}");
        }
    }
}
