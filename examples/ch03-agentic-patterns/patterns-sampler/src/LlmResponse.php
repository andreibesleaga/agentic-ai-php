<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * The model's reply plus token usage. `OpenRouterLlm` fills usage from the real
 * API response; `MockLlm` estimates it deterministically (§ MockLlm::complete).
 */
final readonly class LlmResponse
{
    public function __construct(
        public string $text,
        public int $promptTokens,
        public int $completionTokens,
    ) {
    }
}
