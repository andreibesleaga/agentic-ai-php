<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * External intelligence gathering (port of `gatherIntelligence()` in
 * `lib/services/auditor.ts`): fetch the vendor's own `/security` page, then
 * search for breach coverage about it.
 *
 * The two calls are sequential, exactly as in the original. They are
 * independent and could run concurrently — Chapter 1's point is the naive
 * pipeline, and the README says what changes when that stops being acceptable.
 */
final readonly class Auditor
{
    /** The TypeScript's search query, word for word. */
    private const string QUERY_TEMPLATE = 'security breaches or data leaks for %s';

    /** The path appended to the vendor URL before scraping. */
    private const string SECURITY_PATH = '/security';

    public function __construct(
        private Scraper $scraper,
        private Searcher $searcher,
    ) {
    }

    public function gatherIntelligence(string $url): Intelligence
    {
        $docs = $this->scraper->scrape($url . self::SECURITY_PATH);
        $news = $this->searcher->search(sprintf(self::QUERY_TEMPLATE, $url));

        return new Intelligence(
            docs: $docs === '' ? Scraper::NO_DOCS : $docs,
            news: implode("\n", $news),
        );
    }
}
