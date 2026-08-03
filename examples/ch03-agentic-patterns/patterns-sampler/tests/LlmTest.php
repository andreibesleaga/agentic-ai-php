<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch03\PatternsSampler;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\LlmFactory;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\MockLlm;
use AgenticAi\Ch03\PatternsSampler\OpenRouterLlm;
use AgenticAi\Ch03\PatternsSampler\Patterns\FiveStepLoop;
use PHPUnit\Framework\TestCase;

/**
 * The offline-determinism seam: MockLlm queue semantics, LlmFactory selection,
 * and the manual JSON validators that stand in for a schema library (§C.0).
 */
final class LlmTest extends TestCase
{
    public function testMockLlmConsumesScriptInOrder(): void
    {
        $llm = new MockLlm(['first', 'second']);

        $r1 = $llm->complete(new LlmRequest(system: 'sys', user: 'user'));
        $r2 = $llm->complete(new LlmRequest(system: 'sys', user: 'user'));

        self::assertSame('first', $r1->text);
        self::assertSame('second', $r2->text);
        self::assertFalse($llm->isLive());
        self::assertSame(0, $llm->remaining());
    }

    public function testMockLlmThrowsWhenScriptDrained(): void
    {
        $llm = new MockLlm([]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/drained/');
        $llm->complete(new LlmRequest(system: 'sys', user: 'user'));
    }

    public function testMockLlmEstimatesUsageDeterministically(): void
    {
        $llm = new MockLlm(['abcd']); // 4-char completion
        $res = $llm->complete(new LlmRequest(system: 'ab', user: 'cd')); // 4-char prompt

        // ceil(chars / 4) via intdiv(chars + 3, 4) — no floats involved.
        self::assertSame(intdiv(4 + 3, 4), $res->promptTokens);
        self::assertSame(intdiv(4 + 3, 4), $res->completionTokens);
    }

    public function testFactoryPicksMockWithoutApiKey(): void
    {
        $previous = getenv('OPENROUTER_API_KEY');
        putenv('OPENROUTER_API_KEY');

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

    public function testFactoryPicksOpenRouterWithApiKey(): void
    {
        $previous = getenv('OPENROUTER_API_KEY');
        putenv('OPENROUTER_API_KEY=test-key');

        try {
            $llm = LlmFactory::make(['unused']);
            self::assertInstanceOf(OpenRouterLlm::class, $llm);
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

            return;
        }
        putenv("OPENROUTER_API_KEY={$previous}");
    }

    public function testJsonDecodeRejectsInvalidJsonWithTypedError(): void
    {
        $result = Json::decode('this is not json');

        self::assertFalse($result['ok']);
        self::assertStringContainsString('invalid JSON', $result['error']);
    }

    public function testJsonDecodeStripsMarkdownFence(): void
    {
        $result = Json::decode("```json\n{\"a\":1}\n```");

        self::assertTrue($result['ok']);
        self::assertSame(['a' => 1], $result['value']);
    }

    public function testPatternValidatorRejectsBadShapeWithTypedError(): void
    {
        // FiveStepLoop::parseAction is a representative hand-written validator
        // (the manual substitute for a zod schema, §C.0/§5).
        $result = FiveStepLoop::parseAction('{"action":"jump"}');

        self::assertFalse($result['ok']);
        self::assertStringContainsString('action', $result['error']);
    }
}
