<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Integration;

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\ConfigLoader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\BadGatewayException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\ProxyHandler;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\FakeCircuitBreaker;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\StubUpstream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/proxy-handler.test.ts`.
 *
 * Vitest replaces `global.fetch`; here the PSR-18 client is a constructor
 * argument, so nothing global is patched and no socket is opened — which is why
 * this sits in the integration tier rather than the unit tier: it exercises a
 * real adapter against a fake transport.
 *
 * The order the class enforces is the subject of half these cases: the *body* is
 * judged before the breaker is told, so a 200 carrying an HTML error page counts
 * as a failure — which is what you want when a provider starts serving a
 * captive portal.
 */
final class ProxyHandlerTest extends TestCase
{
    #[Test]
    public function it_relays_a_successful_response_and_records_a_success(): void
    {
        $breaker = new FakeCircuitBreaker();
        $upstream = new StubUpstream(StubUpstream::json(200, ['ok' => true]));

        $response = self::handler($breaker, $upstream)->forward('{"model":"gpt-4o"}', 'gpt-4o');

        self::assertSame(200, $response->status);
        self::assertSame(['ok' => true], $response->body);
        self::assertSame(1, $breaker->successes);
        self::assertSame(0, $breaker->failures);
    }

    #[Test]
    public function it_posts_the_request_body_verbatim_to_the_normalised_url(): void
    {
        $upstream = new StubUpstream(StubUpstream::json(200, ['ok' => true]));

        self::handler(upstream: $upstream)->forward('{"model":"gpt-4o"}', 'gpt-4o');

        $sent = $upstream->requests[0];

        self::assertSame('POST', $sent->getMethod());
        self::assertSame('https://api.openai.com/v1/chat/completions', (string) $sent->getUri());
        self::assertSame('{"model":"gpt-4o"}', (string) $sent->getBody());
    }

    #[Test]
    public function it_reuses_an_upstream_base_url_that_already_ends_with_v1(): void
    {
        $upstream = new StubUpstream(StubUpstream::json(200, ['ok' => true]));

        self::handler(upstream: $upstream, upstreamUrl: 'https://openrouter.ai/api/v1')
            ->forward('{"model":"gpt-4o"}', 'gpt-4o');

        self::assertSame(
            'https://openrouter.ai/api/v1/chat/completions',
            (string) $upstream->requests[0]->getUri(),
        );
    }

    #[Test]
    public function it_sends_the_provider_key_and_never_the_agent_token(): void
    {
        // The agent authenticates to the *proxy* with its own short-lived token
        // and never sees the provider key. That separation is half the reason to
        // run a proxy at all.
        $upstream = new StubUpstream(StubUpstream::json(200, ['ok' => true]));

        self::handler(upstream: $upstream)->forward('{"model":"gpt-4o"}', 'gpt-4o');

        self::assertSame('Bearer test-key', $upstream->requests[0]->getHeaderLine('Authorization'));
        self::assertSame('application/json', $upstream->requests[0]->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function it_attaches_the_eu_ai_act_transparency_headers(): void
    {
        $response = self::handler()->forward('{"model":"gpt-4o"}', 'gpt-4o');

        self::assertSame([
            'X-AI-Provider' => 'openai',
            'X-AI-Model' => 'gpt-4o',
            'X-AI-Generated' => 'true',
            'X-Compliance-Proxy' => 'compliance-proxy/1.0',
        ], $response->headers);
    }

    #[Test]
    public function it_omits_the_transparency_headers_when_the_policy_disables_them(): void
    {
        self::assertSame([], self::handler(transparency: false)->forward('{"model":"gpt-4o"}', 'gpt-4o')->headers);
    }

    #[Test]
    public function it_records_a_failure_for_a_non_success_upstream_status(): void
    {
        $breaker = new FakeCircuitBreaker();
        $upstream = new StubUpstream(StubUpstream::json(502, ['error' => 'bad gateway']));

        $response = self::handler($breaker, $upstream, upstreamUrl: 'https://openrouter.ai/api')
            ->forward('{"model":"gpt-4o"}', 'gpt-4o');

        self::assertSame(502, $response->status);
        self::assertSame(['error' => 'bad gateway'], $response->body);
        self::assertSame('openrouter', $response->headers['X-AI-Provider']);
        self::assertSame(1, $breaker->failures);
        self::assertSame(0, $breaker->successes);
    }

    #[Test]
    public function it_sanitises_a_non_json_error_body_and_keeps_the_upstream_status(): void
    {
        $breaker = new FakeCircuitBreaker();
        $upstream = new StubUpstream(StubUpstream::raw(404, 'text/html', '<html>Not Found</html>'));

        $response = self::handler($breaker, $upstream)->forward('{"model":"gpt-4o"}', 'gpt-4o');

        self::assertSame(404, $response->status);
        self::assertSame([
            'error' => 'UpstreamError',
            'message' => 'Upstream returned status 404 with non-JSON content type "text/html"',
        ], $response->body);
        self::assertSame(1, $breaker->failures);
    }

    #[Test]
    public function it_refuses_to_relay_a_successful_non_json_body(): void
    {
        $breaker = new FakeCircuitBreaker();
        $upstream = new StubUpstream(StubUpstream::raw(200, 'text/html', '<html>OK</html>'));

        try {
            self::handler($breaker, $upstream, transparency: false)->forward('{"model":"gpt-4o"}', 'gpt-4o');
            self::fail('Expected a BadGatewayException.');
        } catch (BadGatewayException $exception) {
            self::assertSame(
                'Upstream returned unexpected non-JSON content type "text/html"',
                $exception->getMessage(),
            );
        }

        // A 200 whose payload is unusable still counts against the breaker.
        self::assertSame(1, $breaker->failures);
        self::assertSame(0, $breaker->successes);
    }

    #[Test]
    public function it_refuses_an_empty_successful_body(): void
    {
        $breaker = new FakeCircuitBreaker();
        $upstream = new StubUpstream(StubUpstream::raw(200, 'application/json', ''));

        $this->expectException(BadGatewayException::class);
        $this->expectExceptionMessage('Upstream returned an empty response body');

        try {
            self::handler($breaker, $upstream)->forward('{"model":"gpt-4o"}', 'gpt-4o');
        } finally {
            self::assertSame(1, $breaker->failures);
        }
    }

    #[Test]
    public function it_maps_a_transport_failure_to_a_bad_gateway(): void
    {
        $breaker = new FakeCircuitBreaker();
        $upstream = new StubUpstream(StubUpstream::unreachable());

        try {
            self::handler($breaker, $upstream, transparency: false)->forward('{"model":"gpt-4o"}', 'gpt-4o');
            self::fail('Expected a BadGatewayException.');
        } catch (BadGatewayException $exception) {
            // The provider's own error text never reaches the caller.
            self::assertSame('Upstream request failed', $exception->getMessage());
            self::assertSame('network down', $exception->getPrevious()?->getMessage());
        }

        self::assertSame(1, $breaker->failures);
    }

    private static function handler(
        ?FakeCircuitBreaker $breaker = null,
        ?StubUpstream $upstream = null,
        bool $transparency = true,
        string $upstreamUrl = 'https://api.openai.com',
    ): ProxyHandler {
        return new ProxyHandler(
            self::config($upstreamUrl),
            $breaker ?? new FakeCircuitBreaker(),
            $transparency,
            $upstream ?? new StubUpstream(StubUpstream::json(200, ['ok' => true])),
        );
    }

    private static function config(string $upstreamUrl): Config
    {
        return ConfigLoader::fromEnvironment([
            'UPSTREAM_URL' => $upstreamUrl,
            'UPSTREAM_API_KEY' => 'test-key',
            'JWT_SECRET' => 'test-secret',
        ]);
    }
}
