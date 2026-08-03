<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Integration;

use AgenticAi\Ch01\EnterpriseRiskAuditor\FixtureSearcher;
use AgenticAi\Ch01\EnterpriseRiskAuditor\TavilySearcher;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * The live Tavily client, offline — same approach as the Firecrawl test: the
 * real request builder runs, a `MockHandler` answers, and the wire format is
 * asserted rather than assumed.
 *
 * PHPMD's class-size and coupling limits are written for production classes.
 * A test class names every type it exercises and grows one public method per
 * behaviour, which is precisely the house style — so the relevant rules are
 * suppressed here rather than obeyed by merging assertions.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class TavilySearcherTest extends TestCase
{
    private MockHandler $transport;

    protected function setUp(): void
    {
        $this->transport = new MockHandler();
    }

    private function searcher(Response|\Throwable $reply): TavilySearcher
    {
        $this->transport->append($reply);
        $fixtures = dirname(__DIR__, 2) . '/fixtures';

        return new TavilySearcher('tvly-test', new FixtureSearcher($fixtures), new Client(['handler' => $this->transport]));
    }

    private function lastRequest(): RequestInterface
    {
        $request = $this->transport->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $request);

        return $request;
    }

    #[Test]
    public function it_posts_the_documented_search_request(): void
    {
        $reply = new Response(200, [], '{"results":[{"content":"a"},{"content":"b"}]}');

        $results = $this->searcher($reply)->search('breaches for acme');

        $request = $this->lastRequest();
        self::assertSame(['a', 'b'], $results);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.tavily.com/search', (string) $request->getUri());
        self::assertSame('Bearer tvly-test', $request->getHeaderLine('Authorization'));
        self::assertSame(
            ['query' => 'breaches for acme', 'search_depth' => 'advanced'],
            json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function it_keeps_only_string_contents(): void
    {
        $reply = new Response(200, [], '{"results":[{"content":"kept"},{"url":"no content"},{"content":7},"junk"]}');

        self::assertSame(['kept'], $this->searcher($reply)->search('anything'));
    }

    #[Test]
    public function it_returns_nothing_when_the_reply_has_no_results_array(): void
    {
        self::assertSame([], $this->searcher(new Response(200, [], '{"answer":"none"}'))->search('anything'));
    }

    #[Test]
    public function it_degrades_to_the_fixture_when_the_call_raises(): void
    {
        $searcher = $this->searcher(new \RuntimeException('too slow'));

        $results = $searcher->search('security breaches or data leaks for https://acme.com');

        self::assertNotEmpty($results);
        self::assertStringContainsString('Acme Corp', implode(' ', $results));
    }

    #[Test]
    public function it_degrades_to_the_fixture_on_an_http_error(): void
    {
        self::assertNotEmpty($this->searcher(new Response(429, [], 'rate limited'))->search('anything'));
    }
}
