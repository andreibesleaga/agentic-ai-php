<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Integration;

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\CompletionsController;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\Fixtures;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\ProxyHarness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of the transport half of `tests/integration/server.test.ts`: routing,
 * identity, the rate budget and the two ways a body can be unacceptable.
 *
 * Fastify's `app.inject()` becomes an in-process PSR-7 request handed straight
 * to the Slim app. Nothing binds a port, nothing sleeps, no key is required.
 * The guard chain and the upstream relay have their own suites.
 */
final class ServerTest extends TestCase
{
    use ProxySuite;

    #[Test]
    public function the_health_endpoint_answers_200(): void
    {
        $response = $this->proxy->get('/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok'], ProxyHarness::decode($response));
    }

    #[Test]
    public function every_response_carries_the_security_headers(): void
    {
        $response = $this->proxy->get('/health');

        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
    }

    #[Test]
    public function a_request_with_no_token_is_refused(): void
    {
        $response = $this->proxy->post(json_encode(Fixtures::chatBody(), JSON_THROW_ON_ERROR));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame([
            'error' => 'Unauthorized',
            'message' => 'Invalid or missing JWT token',
        ], ProxyHarness::decode($response));
        self::assertSame([], $this->proxy->upstream->requests);
    }

    #[Test]
    #[DataProvider('rejectedTokens')]
    public function a_token_the_proxy_cannot_trust_is_refused_the_same_way(string $token): void
    {
        // Every rejection is the same answer. Distinguishing "expired" from
        // "forged" here would hand an attacker an oracle.
        $response = $this->proxy->prompt('Hello', $token);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Unauthorized', ProxyHarness::decode($response)['error']);
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedTokens(): iterable
    {
        yield 'not a JWT' => ['invalid.token.here'];
        yield 'signed with another secret' => [Fixtures::signJwt(
            ['sub' => 'agent-001', 'roles' => ['researcher']],
            'a-different-secret-of-at-least-32-characters',
        )];
        // A fixed instant in the past, so this can never start passing for the
        // wrong reason as the clock moves.
        yield 'expired' => [Fixtures::signJwt([
            'sub' => 'agent-001',
            'roles' => ['researcher'],
            'iat' => 1_700_000_000,
            'exp' => 1_700_003_600,
        ])];
    }

    #[Test]
    public function it_rate_limits_repeated_requests_from_the_same_agent(): void
    {
        $proxy = ProxyHarness::create($this->subdirectory('rate-limited'), rateLimitMax: 1);

        $first = $proxy->prompt('Hello');
        $second = $proxy->prompt('Hello');

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(429, $second->getStatusCode());
        self::assertSame([
            'error' => 'RateLimited',
            'message' => 'Rate limit exceeded. Retry after 60s',
            'statusCode' => 429,
        ], ProxyHarness::decode($second));
    }

    #[Test]
    public function the_budget_is_per_agent_rather_than_per_deployment(): void
    {
        // Keyed on the verified JWT subject, so two agents behind one NAT do not
        // share a budget.
        $proxy = ProxyHarness::create($this->subdirectory('per-agent'), rateLimitMax: 1);

        $proxy->prompt('Hello', Fixtures::token(['researcher'], 'agent-001'));
        $other = $proxy->prompt('Hello', Fixtures::token(['researcher'], 'agent-002'));

        self::assertSame(200, $other->getStatusCode());
    }

    #[Test]
    public function the_budget_returns_once_the_window_has_slid_past_the_hits(): void
    {
        $proxy = ProxyHarness::create($this->subdirectory('window'), rateLimitMax: 1);
        $proxy->prompt('Hello');
        self::assertSame(429, $proxy->prompt('Hello')->getStatusCode());

        $proxy->clock->advance(60_001);

        self::assertSame(200, $proxy->prompt('Hello')->getStatusCode());
    }

    #[Test]
    public function it_refuses_an_oversized_payload(): void
    {
        // An oversized prompt is a denial-of-service vector long before it is a
        // policy question, so the cap is checked before anything else.
        $response = $this->proxy->postJson(
            Fixtures::chatBody(str_repeat('A', CompletionsController::MAX_BODY_BYTES)),
        );

        self::assertSame(413, $response->getStatusCode());
        self::assertSame('PayloadTooLarge', ProxyHarness::decode($response)['error']);
        self::assertSame([], $this->proxy->upstream->requests);
    }

    #[Test]
    public function it_refuses_a_body_that_is_not_a_chat_completion_request(): void
    {
        $response = $this->proxy->postJson(['nope' => true]);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([
            'error' => 'BadRequest',
            'message' => 'Body is not a valid chat completion request',
        ], ProxyHarness::decode($response));
    }

    #[Test]
    public function it_refuses_a_body_that_is_not_json_at_all(): void
    {
        $response = $this->proxy->post('{not json', Fixtures::token());

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('BadRequest', ProxyHarness::decode($response)['error']);
    }

    #[Test]
    public function an_unknown_route_answers_json_and_still_carries_the_security_headers(): void
    {
        // The error handler never leaks a stack trace: this process holds a
        // provider key, and an error message is a map of its inside.
        $response = $this->proxy->get('/not-a-route');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('NotFound', ProxyHarness::decode($response)['error']);
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }
}
