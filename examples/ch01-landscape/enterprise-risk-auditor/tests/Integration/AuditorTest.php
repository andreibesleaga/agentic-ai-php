<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Integration;

use AgenticAi\Ch01\EnterpriseRiskAuditor\Auditor;
use AgenticAi\Ch01\EnterpriseRiskAuditor\ComplianceCheck;
use AgenticAi\Ch01\EnterpriseRiskAuditor\FixtureScraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\FixtureSearcher;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Scraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Searcher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The research stage — a translation of `tests/auditor.test.ts`, plus the
 * offline fixture path the TypeScript original does not have.
 *
 * PHPMD's class-size and coupling limits are written for production classes.
 * A test class names every type it exercises and grows one public method per
 * behaviour, which is precisely the house style — so the relevant rules are
 * suppressed here rather than obeyed by merging assertions.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final class AuditorTest extends TestCase
{
    private function fixtureDir(): string
    {
        return dirname(__DIR__, 2) . '/fixtures';
    }

    private function scraper(): FixtureScraper
    {
        return new FixtureScraper($this->fixtureDir());
    }

    private function searcher(): FixtureSearcher
    {
        return new FixtureSearcher($this->fixtureDir());
    }

    // --- ported from tests/auditor.test.ts ----------------------------------

    #[Test]
    public function it_returns_docs_from_the_scraper_and_news_from_the_searcher(): void
    {
        $auditor = new Auditor(
            new RecordingScraper('# Security\nWe support MFA and SOC2 Type II.'),
            new RecordingSearcher(['No recent data breaches found for this vendor.']),
        );

        $result = $auditor->gatherIntelligence('https://example.com');

        self::assertStringContainsString('MFA', $result->docs);
        self::assertStringContainsString('No recent data breaches', $result->news);
    }

    #[Test]
    public function it_appends_security_to_the_vendor_url_when_scraping(): void
    {
        $scraper = new RecordingScraper('docs');

        (new Auditor($scraper, new RecordingSearcher([])))->gatherIntelligence('https://example.com');

        self::assertSame(['https://example.com/security'], $scraper->urls);
    }

    #[Test]
    public function it_falls_back_to_no_security_docs_when_the_scrape_returns_nothing(): void
    {
        $auditor = new Auditor(new RecordingScraper(''), new RecordingSearcher([]));

        self::assertSame(Scraper::NO_DOCS, $auditor->gatherIntelligence('https://example.com')->docs);
    }

    #[Test]
    public function it_joins_multiple_search_snippets_with_newlines(): void
    {
        $auditor = new Auditor(new RecordingScraper('docs'), new RecordingSearcher(['a', 'b']));

        self::assertSame("a\nb", $auditor->gatherIntelligence('https://example.com')->news);
    }

    #[Test]
    public function its_search_query_names_the_vendor(): void
    {
        $searcher = new RecordingSearcher([]);

        (new Auditor(new RecordingScraper('docs'), $searcher))->gatherIntelligence('https://acme.com');

        self::assertSame(['security breaches or data leaks for https://acme.com'], $searcher->queries);
    }

    // --- the offline fixture path -------------------------------------------

    #[Test]
    public function the_fixture_scraper_renders_a_checked_in_security_page(): void
    {
        $markdown = $this->scraper()->scrape('https://acme.com/security');

        self::assertStringContainsString('# Security at Acme Corp', $markdown);
        self::assertStringContainsString('TLS 1.3', $markdown);
        self::assertStringNotContainsString('console.log', $markdown);
    }

    #[Test]
    public function the_fixture_scraper_returns_the_typescript_fallback_for_an_unknown_vendor(): void
    {
        self::assertSame(Scraper::NO_DOCS, $this->scraper()->scrape('https://nobody-has-a-fixture.example/security'));
    }

    #[Test]
    public function the_fixture_scraper_ignores_a_url_with_no_usable_host(): void
    {
        self::assertSame(Scraper::NO_DOCS, $this->scraper()->scrape('not a url at all'));
    }

    #[Test]
    public function the_fixture_scraper_cannot_be_walked_out_of_its_directory(): void
    {
        self::assertSame(Scraper::NO_DOCS, $this->scraper()->scrape('https://../../../etc/passwd'));
    }

    #[Test]
    public function the_fixture_scraper_ignores_a_www_prefix(): void
    {
        self::assertStringContainsString('Acme Corp', $this->scraper()->scrape('https://www.acme.com/security'));
    }

    #[Test]
    public function the_fixture_searcher_matches_on_the_host_named_in_the_query(): void
    {
        $results = $this->searcher()->search('security breaches or data leaks for https://acme.com');

        self::assertStringContainsString('breach', strtolower(implode(' ', $results)));
    }

    #[Test]
    public function the_fixture_searcher_falls_back_to_the_default_entry(): void
    {
        $results = $this->searcher()->search('security breaches or data leaks for https://unknown.example');

        self::assertNotEmpty($results);
        foreach ($results as $result) {
            self::assertStringContainsString('no ', strtolower($result));
        }
    }

    #[Test]
    public function the_fixture_searcher_survives_a_missing_file(): void
    {
        self::assertSame([], (new FixtureSearcher('/nonexistent/fixtures'))->search('anything'));
    }

    #[Test]
    public function the_two_shipped_vendor_fixtures_are_a_contrasting_pair(): void
    {
        // The keyless demo needs both a bad and a good vendor to be worth
        // reading — and both are invented, on purpose.
        $check = new ComplianceCheck();

        self::assertCount(4, $check->run($this->scraper()->scrape('https://acme.com/security')));
        self::assertSame([], $check->run($this->scraper()->scrape('https://northwind-secure.example/security')));
    }
}

final class RecordingScraper implements Scraper
{
    /** @var list<string> */
    public array $urls = [];

    public function __construct(private readonly string $markdown)
    {
    }

    public function scrape(string $url): string
    {
        $this->urls[] = $url;

        return $this->markdown;
    }
}

final class RecordingSearcher implements Searcher
{
    /** @var list<string> */
    public array $queries = [];

    /** @param list<string> $results */
    public function __construct(private readonly array $results)
    {
    }

    /** @return list<string> */
    public function search(string $query): array
    {
        $this->queries[] = $query;

        return $this->results;
    }
}
