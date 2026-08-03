<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Memory;

/** One stored memory. Immutable: a memory that can be edited is not a memory. */
final readonly class MemoryEntry
{
    /** @param list<float> $embedding */
    public function __construct(
        public string $id,
        public string $content,
        public array $embedding,
        public MemoryStamp $stamp,
    ) {
    }
}
