<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Token usage for one model call — the unit {@see Budget} charges against.
 * The field names are the Anthropic wire names, camelCased.
 */
final readonly class Usage
{
    public function __construct(
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {
    }

    public function total(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }
}
