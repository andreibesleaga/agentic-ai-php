<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Memory;

/**
 * The retrieval result shape from §5.4 — **kept exactly as the TypeScript
 * original names it**, because these four field names are printed in the book.
 *
 * The three scoring terms travel alongside the entry so a ranking stays
 * inspectable: you can always see *why* a memory won, not just that it did.
 */
final readonly class RetrievedMemory
{
    public function __construct(
        public MemoryEntry $entry,
        public float $hybridScore,
        public float $cosineSimilarity,
        public float $recencyDecay,
    ) {
    }
}
