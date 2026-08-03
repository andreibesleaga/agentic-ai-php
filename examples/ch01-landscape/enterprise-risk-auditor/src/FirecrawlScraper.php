<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

use GuzzleHttp\Client;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Live Firecrawl over plain HTTP (port of the `@mendable/firecrawl-js` half of
 * `lib/services/auditor.ts`).
 *
 * The TypeScript calls `scrapeUrl(url, { formats: ['markdown'] })`; on the wire
 * that is `POST https://api.firecrawl.dev/v1/scrape` with a bearer token and
 * `{"url": ..., "formats": ["markdown"]}`. Guzzle sends exactly that, which is
 * one dependency fewer than an SDK and — more usefully — lets the tests drive
 * the real request-building code through a `MockHandler` and assert the
 * endpoint, the headers and the body.
 *
 * A call that fails degrades to `$fallback` (the fixture scraper) rather than
 * throwing: a flaky network should cost the audit its inputs, not its life.
 */
final class FirecrawlScraper implements Scraper
{
    public const BASE_URL = 'https://api.firecrawl.dev/v1';

    private const TIMEOUT_SECONDS = 60;

    private readonly ClientInterface $http;

    public function __construct(
        private readonly string $apiKey,
        private readonly Scraper $fallback,
        ?ClientInterface $http = null,
        private readonly string $baseUrl = self::BASE_URL,
    ) {
        $this->http = $http ?? new Client(['timeout' => self::TIMEOUT_SECONDS]);
    }

    public function scrape(string $url): string
    {
        try {
            $response = $this->http->sendRequest($this->buildRequest($url));
            $payload = $this->readResponse((string) $response->getBody());
        } catch (\Throwable) {
            // Deliberately broad: ANY transport, HTTP or decoding failure means
            // the same thing here — use the offline twin and keep auditing.
            return $this->fallback->scrape($url);
        }

        return $payload->hasDocs() ? (string) $payload->markdown : self::NO_DOCS;
    }

    private function buildRequest(string $url): RequestInterface
    {
        return new \GuzzleHttp\Psr7\Request(
            'POST',
            $this->baseUrl . '/scrape',
            [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            json_encode(
                ['url' => $url, 'formats' => ['markdown']],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ),
        );
    }

    /** The whole `mixed` → typed narrowing, in one place. */
    private function readResponse(string $body): FirecrawlScrapeResponse
    {
        /** @var mixed $decoded */
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            return new FirecrawlScrapeResponse(false, null);
        }

        // Firecrawl omits `success` on some plans; absent means "not an error".
        $success = ($decoded['success'] ?? true) === true;
        $data = $decoded['data'] ?? null;
        $markdown = is_array($data) ? ($data['markdown'] ?? null) : null;

        return new FirecrawlScrapeResponse($success, is_string($markdown) ? $markdown : null);
    }
}
