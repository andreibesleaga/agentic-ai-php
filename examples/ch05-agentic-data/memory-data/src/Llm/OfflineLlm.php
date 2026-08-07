<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Llm;

use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;

/**
 * The keyless lane: hand back the caller's fallback brief, and a deterministic
 * pseudo-embedding instead of a network round trip.
 *
 * No clock, no randomness, no I/O — so the demo prints the same bytes on every
 * run and the vault tests can assert on real similarity numbers.
 */
final readonly class OfflineLlm implements Llm
{
    private PseudoEmbedding $embedding;

    public function __construct()
    {
        $this->embedding = new PseudoEmbedding();
    }

    public function isLive(): bool
    {
        return false;
    }

    public function embed(string $text): array
    {
        return $this->embedding->vectorFor($text);
    }

    public function generateBrief(string $prompt, ResearchBrief $fallback): GeneratedBrief
    {
        return new GeneratedBrief(brief: $fallback, totalTokens: 0, live: false);
    }
}
