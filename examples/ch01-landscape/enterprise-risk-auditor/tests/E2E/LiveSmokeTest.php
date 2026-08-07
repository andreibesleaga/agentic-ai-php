<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\E2E;

use AgenticAi\Ch01\EnterpriseRiskAuditor\AuditFactory;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Message;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Role;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Scraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Status;
use AgenticAi\Ch01\EnterpriseRiskAuditor\VendorRiskState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Live smoke tests: one real call per external stage.
 *
 * Excluded from the default suite (`phpunit.xml` excludes the `live` group).
 * Each test skips unless its own key is present, so a partial key set still
 * runs what it can:
 *
 *     TAVILY_API_KEY=... php vendor/bin/phpunit --group live
 *
 * These assert SHAPE ONLY. The live vendor is a real, stable public trust page,
 * but no test here asserts a risk verdict about it — a canned or asserted score
 * for a named company has no place in a book example.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private const string LIVE_VENDOR = 'https://www.cloudflare.com/trust-hub';

    /** @param list<string> $required @return array<string, string> */
    private function envOrSkip(array $required): array
    {
        $env = [];
        foreach ($required as $name) {
            $value = getenv($name);
            if ($value === false || $value === '') {
                self::markTestSkipped("Set {$name} to run this live smoke test.");
            }
            $env[$name] = $value;
        }

        return $env;
    }

    /** @param array<string, string> $env */
    private function factory(array $env): AuditFactory
    {
        return new AuditFactory($env, dirname(__DIR__, 2) . '/fixtures');
    }

    #[Test]
    public function firecrawl_returns_markdown_for_a_real_trust_page(): void
    {
        $env = $this->envOrSkip([AuditFactory::FIRECRAWL_KEY]);

        $markdown = $this->factory($env)->scraper()->scrape(self::LIVE_VENDOR);

        self::assertNotSame('', $markdown);
        self::assertNotSame(Scraper::NO_DOCS, $markdown);
    }

    #[Test]
    public function tavily_returns_result_snippets(): void
    {
        $env = $this->envOrSkip([AuditFactory::TAVILY_KEY]);

        $results = $this->factory($env)->searcher()->search('security breaches or data leaks for cloudflare.com');

        self::assertNotEmpty($results);
    }

    #[Test]
    public function openai_returns_a_non_empty_risk_summary(): void
    {
        $env = $this->envOrSkip([AuditFactory::OPENAI_KEY]);
        $llm = $this->factory($env)->llm();

        self::assertTrue($llm->isLive());
        self::assertNotSame('', trim($llm->summarize(['MFA not documented.'], 'No recent breaches reported.')));
    }

    #[Test]
    public function the_full_audit_halts_and_resumes_against_real_providers(): void
    {
        $env = $this->envOrSkip([AuditFactory::OPENAI_KEY, AuditFactory::TAVILY_KEY, AuditFactory::FIRECRAWL_KEY]);
        $graph = $this->factory($env)->graph();

        $halted = $graph->invoke(
            new VendorRiskState(self::LIVE_VENDOR, ['messages' => [new Message('Begin vendor risk audit.', Role::Human)]]),
            'live-smoke',
        );

        self::assertSame(Status::AwaitingApproval, $halted->status);
        self::assertGreaterThanOrEqual(0, $halted->riskScore);
        self::assertLessThanOrEqual(100, $halted->riskScore);

        $graph->updateState('live-smoke', true);
        self::assertSame(Status::Complete, $graph->invoke(null, 'live-smoke')->status);
    }
}
