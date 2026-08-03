<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * "Search the web for this and give me the result snippets." The second I/O
 * seam of the research stage.
 *
 * Implementations: {@see TavilySearcher} (real API) and
 * {@see FixtureSearcher} (canned snippets).
 */
interface Searcher
{
    /** @return list<string> */
    public function search(string $query): array;
}
