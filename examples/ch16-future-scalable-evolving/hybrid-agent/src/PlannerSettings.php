<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Which provider the planner talks to, if any.
 *
 * A null key is not an error state — it is the offline mode the whole example
 * is designed to run in. The TypeScript's `getApiKey()` throws instead; see the
 * README's "Simplifications vs the TypeScript version".
 */
final readonly class PlannerSettings
{
    public function __construct(
        public ?string $apiKey,
        public string $model = OpenRouterPlanner::DEFAULT_MODEL,
        public string $baseUrl = OpenRouterPlanner::OPENROUTER_BASE_URL,
    ) {
    }
}
