<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Unit;

use AgenticAi\Ch07\ValidationReasoningLoop\LlmFactory;
use AgenticAi\Ch07\ValidationReasoningLoop\OfflineLlm;
use AgenticAi\Ch07\ValidationReasoningLoop\OpenRouterLlm;
use PHPUnit\Framework\TestCase;

/**
 * Which arm of the seam a given machine gets.
 *
 * The environment is injected into the factory, so nothing here reads or writes
 * the real one — and the keyless case is the default rather than a special case.
 */
final class LlmFactoryTest extends TestCase
{
    public function testNoKeyMeansTheOfflineArmAndNoCall(): void
    {
        $llm = (new LlmFactory([]))->make();

        self::assertInstanceOf(OfflineLlm::class, $llm);
        self::assertFalse($llm->isLive());
        self::assertNull($llm->completeJson('sys', 'user'));
    }

    public function testABlankKeyIsTreatedAsNoKey(): void
    {
        self::assertInstanceOf(OfflineLlm::class, (new LlmFactory(['OPENROUTER_API_KEY' => '   ']))->make());
    }

    public function testAKeyMeansTheLiveArm(): void
    {
        $llm = (new LlmFactory(['OPENROUTER_API_KEY' => 'sk-or-test']))->make();

        self::assertInstanceOf(OpenRouterLlm::class, $llm);
        self::assertTrue($llm->isLive());
    }
}
