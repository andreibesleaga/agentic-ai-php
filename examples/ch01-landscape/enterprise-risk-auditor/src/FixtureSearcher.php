<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * Offline Tavily: canned result snippets from `fixtures/search_results.json`,
 * matched on whichever host the query names, else the `default` entry.
 *
 * Like {@see FixtureScraper} this is both the keyless path and the degradation
 * target for the live client. The canned copy is written about fictional
 * vendors and is phrased as reporting, not as a verdict.
 */
final readonly class FixtureSearcher implements Searcher
{
    private const string DEFAULT_KEY = 'default';

    public function __construct(private string $fixtureDir)
    {
    }

    /** @return list<string> */
    public function search(string $query): array
    {
        $canned = $this->load();

        foreach ($canned as $host => $results) {
            if ($host !== self::DEFAULT_KEY && str_contains($query, $host)) {
                return $results;
            }
        }

        return $canned[self::DEFAULT_KEY] ?? [];
    }

    /**
     * Narrows the decoded JSON into `host => snippets` before anything else
     * sees it — the level-9 discipline applies to files as well as to wires.
     *
     * @return array<string, list<string>>
     */
    private function load(): array
    {
        $file = $this->fixtureDir . '/search_results.json';
        $raw = is_file($file) ? file_get_contents($file) : false;
        if ($raw === false) {
            return [];
        }

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $canned = [];
        foreach ($decoded as $host => $results) {
            if (is_string($host) && is_array($results)) {
                $canned[$host] = array_values(array_filter($results, is_string(...)));
            }
        }

        return $canned;
    }
}
