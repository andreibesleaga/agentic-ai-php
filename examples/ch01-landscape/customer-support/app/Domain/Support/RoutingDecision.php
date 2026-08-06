<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The hand-off contract — the TypeScript `TriageResult` plus its provenance.
 *
 * It carries not just *where* the ticket went but *why* (`summary`) and *who
 * decided* (`source`). Both extra fields exist for the transcript, and the
 * transcript exists so the end-to-end test can assert on behaviour rather than
 * on mock calls.
 */
final readonly class RoutingDecision
{
    /**
     * The model answers with one word and reports no confidence of its own, so
     * the LLM route carries a fixed, honest number rather than a fabricated one.
     */
    public const float LLM_CONFIDENCE = 0.9;

    public function __construct(
        public SupportDomain $domain,
        public float $confidence,
        public string $summary,
        public RoutingSource $source,
    ) {
    }

    public static function byLlm(SupportDomain $domain): self
    {
        return new self(
            $domain,
            self::LLM_CONFIDENCE,
            'classified by the routing model',
            RoutingSource::Llm,
        );
    }

    public static function byKeywords(SupportDomain $domain, float $confidence, string $summary): self
    {
        return new self($domain, $confidence, $summary, RoutingSource::Keywords);
    }
}
