<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\Llm;

/**
 * A model client that breaks the seam's rule: it raises instead of returning
 * `null` when the call fails.
 */
final readonly class ThrowingLlm implements Llm
{
    public function completeJson(string $system, string $user): ?string
    {
        throw new \RuntimeException('injected: provider error');
    }

    public function isLive(): bool
    {
        return true;
    }
}
