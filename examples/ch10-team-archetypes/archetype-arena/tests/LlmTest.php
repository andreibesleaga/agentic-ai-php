<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch10\ArchetypeArena;

use AgenticAi\Ch10\ArchetypeArena\FallbackLlm;
use AgenticAi\Ch10\ArchetypeArena\LlmFactory;
use AgenticAi\Ch10\ArchetypeArena\LlmRequest;
use AgenticAi\Ch10\ArchetypeArena\MockLlm;
use PHPUnit\Framework\TestCase;

/** MockLlm queue semantics + LlmFactory selection — the offline-determinism seam. */
final class LlmTest extends TestCase
{
    public function testMockLlmConsumesScriptInOrder(): void
    {
        $llm = new MockLlm(['first', 'second']);

        $r1 = $llm->complete(new LlmRequest('sys', 'user'));
        $r2 = $llm->complete(new LlmRequest('sys', 'user'));

        self::assertSame('first', $r1->text);
        self::assertSame('second', $r2->text);
        self::assertFalse($llm->isLive());
    }

    public function testMockLlmThrowsWhenScriptDrained(): void
    {
        $llm = new MockLlm([]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/drained/');
        $llm->complete(new LlmRequest('sys', 'user'));
    }

    public function testMockLlmEstimatesUsageDeterministically(): void
    {
        // ceil(strlen / 4) via intdiv(strlen + 3, 4).
        self::assertSame(0, MockLlm::estimateTokens(''));
        self::assertSame(1, MockLlm::estimateTokens('abc'));
        self::assertSame(1, MockLlm::estimateTokens('abcd'));
        self::assertSame(2, MockLlm::estimateTokens('abcde'));
    }

    public function testFactoryPicksMockWithoutApiKey(): void
    {
        $previous = getenv('OPENROUTER_API_KEY');
        putenv('OPENROUTER_API_KEY');
        unset($_ENV['OPENROUTER_API_KEY'], $_SERVER['OPENROUTER_API_KEY']);

        try {
            $llm = LlmFactory::make(['scripted']);
            self::assertInstanceOf(MockLlm::class, $llm);
            self::assertFalse($llm->isLive());
        } finally {
            if ($previous !== false) {
                putenv("OPENROUTER_API_KEY={$previous}");
            }
        }
    }

    public function testFactoryPicksTheLiveClientBehindTheFallbackWithApiKey(): void
    {
        $previous = getenv('OPENROUTER_API_KEY');
        putenv('OPENROUTER_API_KEY=test-key');

        try {
            $llm = LlmFactory::make(['unused']);
            self::assertInstanceOf(FallbackLlm::class, $llm);
            self::assertTrue($llm->isLive());
        } finally {
            self::restoreOpenRouterApiKey($previous);
        }
    }

    /**
     * A `return` inside the `finally` above would swallow any assertion
     * failure thrown by the try block, so the restore logic lives here
     * instead, where an early return is safe.
     */
    private static function restoreOpenRouterApiKey(string|false $previous): void
    {
        if ($previous === false) {
            putenv('OPENROUTER_API_KEY');
            unset($_ENV['OPENROUTER_API_KEY'], $_SERVER['OPENROUTER_API_KEY']);

            return;
        }
        putenv("OPENROUTER_API_KEY={$previous}");
    }
}
