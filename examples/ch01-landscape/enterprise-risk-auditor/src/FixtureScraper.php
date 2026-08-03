<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * Offline Firecrawl: renders `fixtures/security_pages/<host>.html` to markdown.
 *
 * This is what makes the fetch stage runnable with no key and no network — and
 * it is also the fallback {@see FirecrawlScraper} degrades to when a live call
 * fails. A vendor with no checked-in page yields {@see Scraper::NO_DOCS}, the
 * exact string the TypeScript original produces on a Firecrawl miss, so the
 * downstream stages cannot tell the difference.
 *
 * The two shipped vendors are fictional on purpose: publishing a canned risk
 * score for a real, named company would be indefensible in a book example.
 */
final class FixtureScraper implements Scraper
{
    /** Hostnames only — no slashes, no `..`, nothing that could escape the dir. */
    private const SAFE_HOST = '/^[a-z0-9][a-z0-9.\-]*$/i';

    public function __construct(
        private readonly string $fixtureDir,
        private readonly HtmlToMarkdown $renderer = new HtmlToMarkdown(),
    ) {
    }

    public function scrape(string $url): string
    {
        $host = $this->hostOf($url);
        if ($host === null) {
            return self::NO_DOCS;
        }

        $page = $this->fixtureDir . '/security_pages/' . $host . '.html';
        if (!is_file($page)) {
            return self::NO_DOCS;
        }

        $html = file_get_contents($page);

        return $html === false ? self::NO_DOCS : $this->renderer->convert($html);
    }

    /** `https://acme.com/security` → `acme.com`; bare hosts pass through. */
    private function hostOf(string $url): ?string
    {
        $normalised = str_contains($url, '//') ? $url : '//' . $url;
        $host = parse_url($normalised, PHP_URL_HOST);
        if (!is_string($host)) {
            return null;
        }

        $host = strtolower(preg_replace('/^www\./i', '', $host) ?? $host);

        return preg_match(self::SAFE_HOST, $host) === 1 ? $host : null;
    }
}
