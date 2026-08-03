<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * "Give me this page as markdown." One of the two I/O seams the research stage
 * knows about, and the reason the fetch step can run live or offline.
 *
 * Implementations: {@see FirecrawlScraper} (real API) and
 * {@see FixtureScraper} (checked-in HTML).
 */
interface Scraper
{
    /**
     * The exact string the TypeScript original falls back to when Firecrawl
     * returns no markdown. Every implementation returns it on a miss, so
     * downstream behaviour is identical live and offline.
     */
    public const NO_DOCS = 'No security docs found.';

    public function scrape(string $url): string;
}
