<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Integration;

use AgenticAi\Ch01\EnterpriseRiskAuditor\FirecrawlScraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\FixtureScraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Scraper;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * The live Firecrawl client, offline.
 *
 * The TypeScript suite mocks the `@mendable/firecrawl-js` module away. This
 * port calls the HTTP API directly, so the real request-building code runs
 * against a Guzzle `MockHandler`: no network, but the endpoint, the headers and
 * the JSON body are asserted. That is a stronger test than stubbing the client,
 * and it is still perfectly keyless.
 *
 * PHPMD's class-size and coupling limits are written for production classes.
 * A test class names every type it exercises and grows one public method per
 * behaviour, which is precisely the house style — so the relevant rules are
 * suppressed here rather than obeyed by merging assertions.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class FirecrawlScraperTest extends TestCase
{
    private MockHandler $transport;

    protected function setUp(): void
    {
        $this->transport = new MockHandler();
    }

    private function scraper(Response|\Throwable $reply, string $baseUrl = FirecrawlScraper::BASE_URL): FirecrawlScraper
    {
        $this->transport->append($reply);

        return new FirecrawlScraper(
            'fc-test',
            new FixtureScraper($this->fixtureDir()),
            new Client(['handler' => $this->transport]),
            $baseUrl,
        );
    }

    private function fixtureDir(): string
    {
        return dirname(__DIR__, 2) . '/fixtures';
    }

    private function lastRequest(): RequestInterface
    {
        $request = $this->transport->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);

        return $request;
    }

    #[Test]
    public function it_posts_the_documented_scrape_request(): void
    {
        $reply = new Response(200, [], (string) json_encode(['success' => true, 'data' => ['markdown' => '# Security']]));

        $markdown = $this->scraper($reply)->scrape('https://acme.com/security');

        $request = $this->lastRequest();
        self::assertSame('# Security', $markdown);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.firecrawl.dev/v1/scrape', (string) $request->getUri());
        self::assertSame('Bearer fc-test', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(
            ['url' => 'https://acme.com/security', 'formats' => ['markdown']],
            json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function it_honours_a_custom_base_url(): void
    {
        $reply = new Response(200, [], '{"data":{"markdown":"x"}}');

        $this->scraper($reply, 'https://firecrawl.internal/v1')->scrape('https://acme.com/security');

        self::assertSame('https://firecrawl.internal/v1/scrape', (string) $this->lastRequest()->getUri());
    }

    /** @return iterable<string, array{string}> */
    public static function repliesWithoutMarkdown(): iterable
    {
        yield 'null markdown' => ['{"success":true,"data":{"markdown":null}}'];
        yield 'unsuccessful' => ['{"success":false,"error":"not found"}'];
        yield 'empty object' => ['{}'];
        yield 'empty markdown' => ['{"success":true,"data":{"markdown":""}}'];
        yield 'markdown is not a string' => ['{"success":true,"data":{"markdown":42}}'];
    }

    #[Test]
    #[DataProvider('repliesWithoutMarkdown')]
    public function it_falls_back_to_the_typescript_string_when_there_is_no_markdown(string $body): void
    {
        // A 200 with nothing usable is an answer, not a failure — so this is
        // the TS "No security docs found.", not the offline fixture.
        self::assertSame(Scraper::NO_DOCS, $this->scraper(new Response(200, [], $body))->scrape('https://acme.com/security'));
    }

    #[Test]
    public function it_degrades_to_the_fixture_when_the_call_raises(): void
    {
        // The offline-fallback invariant, applied to a service call.
        $scraper = $this->scraper(new \RuntimeException('network unreachable'));

        self::assertStringContainsString('Acme Corp', $scraper->scrape('https://acme.com/security'));
    }

    #[Test]
    public function it_degrades_to_the_fixture_on_an_http_error(): void
    {
        self::assertStringContainsString(
            'Acme Corp',
            $this->scraper(new Response(500, [], 'upstream exploded'))->scrape('https://acme.com/security'),
        );
    }

    #[Test]
    public function it_degrades_to_the_fixture_when_the_reply_is_not_json(): void
    {
        self::assertStringContainsString(
            'Acme Corp',
            $this->scraper(new Response(200, [], '<html>maintenance</html>'))->scrape('https://acme.com/security'),
        );
    }
}
