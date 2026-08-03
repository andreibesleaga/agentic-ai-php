<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The narrowed shape of a Firecrawl `POST /v1/scrape` reply:
 * `{"success": true, "data": {"markdown": "..."}}`.
 *
 * This type exists so that `json_decode()`'s `mixed` never travels past the
 * adapter. {@see FirecrawlScraper::readResponse()} is the only thing that
 * builds one, and it validates every field on the way in — the boundary is
 * where wire data becomes trustworthy, which is the actual lesson behind
 * PHPStan level 9.
 */
final readonly class FirecrawlScrapeResponse
{
    public function __construct(
        public bool $success,
        public ?string $markdown,
    ) {
    }

    /** True when there is real markdown to hand to the compliance stage. */
    public function hasDocs(): bool
    {
        return $this->success && $this->markdown !== null && $this->markdown !== '';
    }
}
