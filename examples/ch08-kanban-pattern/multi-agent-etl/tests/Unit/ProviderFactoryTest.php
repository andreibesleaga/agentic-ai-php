<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Unit;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Llm\FallbackProvider;
use AgenticAi\Ch08\MultiAgentEtl\Llm\FixtureProvider;
use AgenticAi\Ch08\MultiAgentEtl\Llm\ProviderFactory;
use PHPUnit\Framework\TestCase;

/**
 * The offline-fallback seam, arm by arm. Arm 3 (a live call that fails) is
 * {@see FallbackProviderTest}'s job.
 */
final class ProviderFactoryTest extends TestCase
{
    public function testWithNoKeyEveryTaskGetsTheDeterministicFixtureProvider(): void
    {
        $factory = ProviderFactory::fromEnvironment([]);

        self::assertFalse($factory->isLive());
        self::assertInstanceOf(FixtureProvider::class, $factory->providerFor(TaskId::TASK1));
    }

    public function testWithAKeyTheLiveProviderIsWrappedInTheOfflineFallback(): void
    {
        $factory = ProviderFactory::fromEnvironment(['OPENAI_API_KEY' => 'sk-test']);

        self::assertTrue($factory->isLive());
        self::assertInstanceOf(FallbackProvider::class, $factory->providerFor(TaskId::TASK4));
    }

    public function testTheViteVariantOfTheKeyNameIsAccepted(): void
    {
        // The TypeScript original reads either name; one .env serves both repos.
        self::assertTrue(ProviderFactory::fromEnvironment(['VITE_OPENAI_API_KEY' => 'sk-test'])->isLive());
    }

    public function testTheExtractorsAndTheReasonersRunOnDifferentModels(): void
    {
        $factory = ProviderFactory::fromEnvironment([]);

        self::assertSame(ProviderFactory::DEFAULT_EXTRACTION_MODEL, $factory->modelFor(TaskId::TASK1));
        self::assertSame(ProviderFactory::DEFAULT_EXTRACTION_MODEL, $factory->modelFor(TaskId::TASK2));
        self::assertSame(ProviderFactory::DEFAULT_REASONING_MODEL, $factory->modelFor(TaskId::TASK3));
        self::assertSame(ProviderFactory::DEFAULT_REASONING_MODEL, $factory->modelFor(TaskId::TASK4));
    }

    public function testModelsCanBeOverriddenFromTheEnvironment(): void
    {
        $factory = ProviderFactory::fromEnvironment([
            'OPENAI_MODEL_EXTRACTION' => 'gpt-5-mini',
            'OPENAI_MODEL_REASONING' => 'gpt-5',
        ]);

        self::assertSame('gpt-5-mini', $factory->modelFor(TaskId::TASK2));
        self::assertSame('gpt-5', $factory->modelFor(TaskId::TASK3));
    }

    public function testTheSameProviderInstanceServesATaskEveryTime(): void
    {
        // Providers record their calls; a test that asserts against them must get
        // back the instance the pipeline actually used.
        $factory = ProviderFactory::fromEnvironment([]);

        self::assertSame($factory->providerFor(TaskId::TASK1), $factory->providerFor(TaskId::TASK1));
        self::assertNotSame($factory->providerFor(TaskId::TASK1), $factory->providerFor(TaskId::TASK2));
    }
}
