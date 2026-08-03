<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Arm one of the seam: no key, so no call. Returning null tells the proposer to
 * use its scripted plans.
 *
 * A null object rather than a null check scattered through the proposer — the
 * loop should not have to know whether a key exists.
 */
final readonly class OfflineLlm implements Llm
{
    public function completeJson(string $system, string $user): ?string
    {
        return null;
    }

    public function isLive(): bool
    {
        return false;
    }
}
