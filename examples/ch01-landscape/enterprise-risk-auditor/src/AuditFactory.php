<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The composition root: turns an environment map into a wired {@see RiskGraph}.
 *
 * Three **independent** key checks, one per external stage. Set only
 * `TAVILY_API_KEY` and the search goes live while fetch and summary stay
 * offline; that is deliberate, because it lets a reader switch on one
 * integration at a time and watch exactly what changes.
 *
 * The environment arrives as a constructor argument rather than being read from
 * `getenv()` in here, so tests configure this object instead of mutating global
 * process state — the determinism rule, applied to configuration. It replaces
 * the TypeScript's two lazily-built module singletons (`getFirecrawl()`,
 * `getSearch()`), which existed for the same reason: the SDKs throw when their
 * key is missing, and something has to decide before they are constructed.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 *
 * A composition root names every class it assembles; that is its entire job,
 * and it is the one place in this example where high coupling is the right
 * answer rather than a smell. Splitting it into per-seam factories would spread
 * the same names over more files without making anything easier to read.
 */
final readonly class AuditFactory
{
    public const string OPENAI_KEY = 'OPENAI_API_KEY';

    public const string OPENAI_MODEL = 'OPENAI_MODEL';

    public const string TAVILY_KEY = 'TAVILY_API_KEY';

    public const string FIRECRAWL_KEY = 'FIRECRAWL_API_KEY';

    /** @param array<string, string> $env */
    public function __construct(
        private array $env,
        private string $fixtureDir,
    ) {
    }

    public function scraper(): Scraper
    {
        $fallback = new FixtureScraper($this->fixtureDir);
        $key = $this->value(self::FIRECRAWL_KEY);

        return $key === null ? $fallback : new FirecrawlScraper($key, $fallback);
    }

    public function searcher(): Searcher
    {
        $fallback = new FixtureSearcher($this->fixtureDir);
        $key = $this->value(self::TAVILY_KEY);

        return $key === null ? $fallback : new TavilySearcher($key, $fallback);
    }

    public function llm(): RiskLlm
    {
        $fallback = new TemplateLlm();
        $key = $this->value(self::OPENAI_KEY);
        if ($key === null) {
            return $fallback;
        }

        return new OpenAiLlm(
            $fallback,
            $key,
            model: $this->value(self::OPENAI_MODEL) ?? OpenAiLlm::DEFAULT_MODEL,
        );
    }

    public function nodes(): Nodes
    {
        return new Nodes(
            new Auditor($this->scraper(), $this->searcher()),
            new ComplianceCheck(),
            $this->llm(),
        );
    }

    public function graph(): RiskGraph
    {
        return new RiskGraph($this->nodes()->pipeline());
    }

    /**
     * Which stages will talk to a real provider, for the CLI's mode banner.
     *
     * @return list<string>
     */
    public function liveStages(): array
    {
        $stages = [
            'openai' => self::OPENAI_KEY,
            'firecrawl' => self::FIRECRAWL_KEY,
            'tavily' => self::TAVILY_KEY,
        ];

        return array_keys(array_filter(
            $stages,
            fn (string $variable): bool => $this->value($variable) !== null,
        ));
    }

    /** An empty variable counts as unset — the usual `.env` accident. */
    private function value(string $name): ?string
    {
        $value = trim($this->env[$name] ?? '');

        return $value === '' ? null : $value;
    }
}
