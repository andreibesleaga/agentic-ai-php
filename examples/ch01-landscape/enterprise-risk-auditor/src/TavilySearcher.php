<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

use GuzzleHttp\Client;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Live Tavily over plain HTTP (port of the `@tavily/core` half of
 * `lib/services/auditor.ts`).
 *
 * The TypeScript calls `tavily().search(query, { searchDepth: 'advanced' })`;
 * on the wire that is `POST https://api.tavily.com/search` with a bearer token
 * and `{"query": ..., "search_depth": "advanced"}`. Same endpoint, same
 * parameters, no SDK — and the tests can assert the request itself.
 *
 * As with {@see FirecrawlScraper}, a failed call degrades to the offline twin.
 */
final class TavilySearcher implements Searcher
{
    public const BASE_URL = 'https://api.tavily.com';

    private const TIMEOUT_SECONDS = 60;

    private readonly ClientInterface $http;

    public function __construct(
        private readonly string $apiKey,
        private readonly Searcher $fallback,
        ?ClientInterface $http = null,
        private readonly string $baseUrl = self::BASE_URL,
    ) {
        $this->http = $http ?? new Client(['timeout' => self::TIMEOUT_SECONDS]);
    }

    /** @return list<string> */
    public function search(string $query): array
    {
        try {
            $response = $this->http->sendRequest($this->buildRequest($query));

            return $this->readResponse((string) $response->getBody())->snippets;
        } catch (\Throwable) {
            // Same deliberate breadth as the scraper: degrade, never crash.
            return $this->fallback->search($query);
        }
    }

    private function buildRequest(string $query): RequestInterface
    {
        return new \GuzzleHttp\Psr7\Request(
            'POST',
            $this->baseUrl . '/search',
            [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            json_encode(
                ['query' => $query, 'search_depth' => 'advanced'],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ),
        );
    }

    /** The whole `mixed` → typed narrowing, in one place. */
    private function readResponse(string $body): TavilySearchResponse
    {
        /** @var mixed $decoded */
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $rows = is_array($decoded) ? ($decoded['results'] ?? null) : null;
        if (!is_array($rows)) {
            return new TavilySearchResponse([]);
        }

        $snippets = [];
        foreach ($rows as $row) {
            $content = is_array($row) ? ($row['content'] ?? null) : null;
            if (is_string($content)) {
                $snippets[] = $content;
            }
        }

        return new TavilySearchResponse($snippets);
    }
}
