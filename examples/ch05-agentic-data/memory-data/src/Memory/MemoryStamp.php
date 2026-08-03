<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Memory;

/**
 * The two facts about a memory that are *not* its content: when it was written
 * and how much it matters.
 *
 * They belong together because they are exactly the two inputs to the beta
 * (recency) and gamma (importance) terms of the hybrid score — the alpha term
 * reads the embedding, and these two read this.
 */
final readonly class MemoryStamp
{
    /**
     * @param float $createdAtMs Unix milliseconds, from the injected clock
     * @param int   $importance  1-10, normalised into the gamma term
     */
    public function __construct(
        public float $createdAtMs,
        public int $importance,
    ) {
    }
}
