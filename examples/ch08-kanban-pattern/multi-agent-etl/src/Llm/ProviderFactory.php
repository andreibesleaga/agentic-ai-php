<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Llm;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\OpenAI\OpenAI;

/**
 * The one place this example decides whether it is talking to a real model.
 *
 * No key → a {@see FixtureProvider} per task: deterministic, offline, free.
 * Key set → NeuronAI's `OpenAI` provider on the model ids the TypeScript
 * original configures, wrapped in a {@see FallbackProvider} so a failed call
 * degrades to the same deterministic output rather than crashing the board.
 *
 * Providers are memoized per task because a provider carries per-call recording:
 * tests fetch the same instance the pipeline used and assert against it.
 */
final class ProviderFactory
{
    /** Model ids copied from the TypeScript original's `llmConfig` blocks. */
    public const string DEFAULT_EXTRACTION_MODEL = 'gpt-4o-mini';

    public const string DEFAULT_REASONING_MODEL = 'gpt-4o';

    /** @var array<string, AIProviderInterface> */
    private array $providers = [];

    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $extractionModel = self::DEFAULT_EXTRACTION_MODEL,
        private readonly string $reasoningModel = self::DEFAULT_REASONING_MODEL,
    ) {
    }

    /**
     * The TypeScript original accepts either name (`VITE_`-prefixed for the
     * playground build); keep both so one `.env` works across the repos.
     *
     * @param array<string, string> $env
     */
    public static function fromEnvironment(array $env): self
    {
        $key = $env['VITE_OPENAI_API_KEY'] ?? $env['OPENAI_API_KEY'] ?? '';

        return new self(
            apiKey: $key === '' ? null : $key,
            extractionModel: $env['OPENAI_MODEL_EXTRACTION'] ?? self::DEFAULT_EXTRACTION_MODEL,
            reasoningModel: $env['OPENAI_MODEL_REASONING'] ?? self::DEFAULT_REASONING_MODEL,
        );
    }

    /** True = calls go to a real provider; false = the deterministic fixtures. */
    public function isLive(): bool
    {
        return $this->apiKey !== null;
    }

    public function providerFor(TaskId $task): AIProviderInterface
    {
        return $this->providers[$task->value] ??= $this->build($task);
    }

    /**
     * Extraction Alpha and Beta run on `gpt-4o-mini`; Transform Delta and QA Gamma
     * run on `gpt-4o` — the split the TypeScript original makes.
     */
    public function modelFor(TaskId $task): string
    {
        return match ($task) {
            TaskId::TASK1, TaskId::TASK2 => $this->extractionModel,
            TaskId::TASK3, TaskId::TASK4 => $this->reasoningModel,
        };
    }

    private function build(TaskId $task): AIProviderInterface
    {
        $offline = new FixtureProvider($task);
        if ($this->apiKey === null) {
            return $offline;
        }

        return new FallbackProvider(
            new OpenAI(key: $this->apiKey, model: $this->modelFor($task)),
            $offline,
        );
    }
}
