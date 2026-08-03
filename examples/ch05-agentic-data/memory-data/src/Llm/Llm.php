<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Llm;

use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;

/**
 * The ONE seam between this example and OpenAI — and the reason the whole
 * demo runs with no API key.
 *
 * Two touchpoints, one invariant. The TypeScript original calls the Vercel AI
 * SDK's `generateObject` (structured generation) and `embed` (vectors); this
 * port calls `openai-php/client` directly — a JSON-schema `response_format`
 * for the first, `/v1/embeddings` for the second — and wraps both in the
 * three-branch rule used everywhere in this repo:
 *
 *   - key absent                      -> deterministic offline output;
 *   - key present                     -> real provider call;
 *   - key present but the call throws -> the SAME deterministic offline output.
 */
interface Llm
{
    /** true = talking to a real provider; false = deterministic offline lane. */
    public function isLive(): bool;

    /** @return list<float> */
    public function embed(string $text): array;

    /**
     * Structured generation against the research-brief schema.
     *
     * `$fallback` is supplied by the caller — the demo owns its offline
     * content, the seam owns the switch. Same division of labour as ch03's
     * scripted `MockLlm`.
     */
    public function generateBrief(string $prompt, ResearchBrief $fallback): GeneratedBrief;
}
