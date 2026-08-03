<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Integration;

use AgenticAi\Ch01\EnterpriseRiskAuditor\AuditFactory;
use AgenticAi\Ch01\EnterpriseRiskAuditor\FirecrawlScraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\FixtureScraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\FixtureSearcher;
use AgenticAi\Ch01\EnterpriseRiskAuditor\OpenAiLlm;
use AgenticAi\Ch01\EnterpriseRiskAuditor\RiskGraph;
use AgenticAi\Ch01\EnterpriseRiskAuditor\TavilySearcher;
use AgenticAi\Ch01\EnterpriseRiskAuditor\TemplateLlm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Key-driven selection at the composition root.
 *
 * The environment is a constructor argument, so these tests never touch
 * `putenv()` and can run in any order — which matters, because the suite runs
 * with `executionOrder="random"`.
 *
 * PHPMD's class-size and coupling limits are written for production classes.
 * A test class names every type it exercises and grows one public method per
 * behaviour, which is precisely the house style — so the relevant rules are
 * suppressed here rather than obeyed by merging assertions.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class AuditFactoryTest extends TestCase
{
    /** @param array<string, string> $env */
    private function factory(array $env = []): AuditFactory
    {
        return new AuditFactory($env, dirname(__DIR__, 2) . '/fixtures');
    }

    #[Test]
    public function without_keys_every_stage_is_offline(): void
    {
        $factory = $this->factory();

        self::assertInstanceOf(FixtureScraper::class, $factory->scraper());
        self::assertInstanceOf(FixtureSearcher::class, $factory->searcher());
        self::assertInstanceOf(TemplateLlm::class, $factory->llm());
        self::assertSame([], $factory->liveStages());
    }

    #[Test]
    public function each_key_switches_only_its_own_stage(): void
    {
        // The whole point of three independent checks: one key, one integration.
        $firecrawlOnly = $this->factory([AuditFactory::FIRECRAWL_KEY => 'fc-test']);

        self::assertInstanceOf(FirecrawlScraper::class, $firecrawlOnly->scraper());
        self::assertInstanceOf(FixtureSearcher::class, $firecrawlOnly->searcher());
        self::assertInstanceOf(TemplateLlm::class, $firecrawlOnly->llm());
        self::assertSame(['firecrawl'], $firecrawlOnly->liveStages());
    }

    #[Test]
    public function the_tavily_key_switches_only_the_search(): void
    {
        $tavilyOnly = $this->factory([AuditFactory::TAVILY_KEY => 'tvly-test']);

        self::assertInstanceOf(TavilySearcher::class, $tavilyOnly->searcher());
        self::assertInstanceOf(FixtureScraper::class, $tavilyOnly->scraper());
        self::assertSame(['tavily'], $tavilyOnly->liveStages());
    }

    #[Test]
    public function the_openai_key_switches_only_the_summary(): void
    {
        $openAiOnly = $this->factory([AuditFactory::OPENAI_KEY => 'sk-test-not-used']);

        self::assertInstanceOf(OpenAiLlm::class, $openAiOnly->llm());
        self::assertTrue($openAiOnly->llm()->isLive());
        self::assertSame(['openai'], $openAiOnly->liveStages());
    }

    #[Test]
    public function all_three_keys_report_all_three_stages(): void
    {
        $factory = $this->factory([
            AuditFactory::OPENAI_KEY => 'sk-test-not-used',
            AuditFactory::TAVILY_KEY => 'tvly-test',
            AuditFactory::FIRECRAWL_KEY => 'fc-test',
        ]);

        self::assertSame(['openai', 'firecrawl', 'tavily'], $factory->liveStages());
    }

    #[Test]
    public function a_blank_variable_counts_as_unset(): void
    {
        // The usual .env accident: `TAVILY_API_KEY=` with nothing after it.
        $factory = $this->factory([AuditFactory::TAVILY_KEY => '   ', AuditFactory::OPENAI_KEY => '']);

        self::assertInstanceOf(FixtureSearcher::class, $factory->searcher());
        self::assertInstanceOf(TemplateLlm::class, $factory->llm());
        self::assertSame([], $factory->liveStages());
    }

    #[Test]
    public function it_builds_a_graph_whose_pipeline_is_the_four_nodes(): void
    {
        $factory = $this->factory();

        self::assertInstanceOf(RiskGraph::class, $factory->graph());
        self::assertCount(4, $factory->nodes()->pipeline());
    }
}
