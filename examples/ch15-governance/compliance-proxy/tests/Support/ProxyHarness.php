<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use AgenticAi\Ch15\ComplianceProxy\Application\PipelineDependencies;
use AgenticAi\Ch15\ComplianceProxy\Application\RequestPipeline;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreaker;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\FixedClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\FrozenClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\ConfigLoader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\DefaultSecurityPatterns;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\FileAuditLogger;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\HeuristicFirewall;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\AppFactory;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\CompletionsController;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\JwtAuthenticator;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\ProxyHandler;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\SlidingWindowRateLimiter;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy\YamlPolicyEngine;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\SlidingWindowBreaker;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * The real Slim application, driven with in-process PSR-7 requests.
 *
 * This is the PHP equivalent of Fastify's `app.inject()` and FastAPI's
 * `TestClient`: the wiring below is exactly what `ProxyBuilder` does in
 * production — one breaker shared between the pipeline and the proxy handler
 * included — with two substitutions, both of them seams the design already
 * provides. The PSR-18 client becomes {@see StubUpstream}, and both clocks
 * become fixed, so the rate-limit and breaker windows are driven by hand rather
 * than by waiting.
 *
 * `tests/integration/https-listener.test.ts` has no counterpart here: this port
 * terminates TLS at a reverse proxy (see the README), so there is no native
 * HTTPS listener to test.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") this class *is* the object
 * graph — it exists precisely to name every collaborator the composition root
 * names, so that a test never has to.
 */
final class ProxyHarness
{
    /** @param App<ContainerInterface|null> $app */
    private function __construct(
        public readonly App $app,
        public readonly StubUpstream $upstream,
        public readonly FixedClock $clock,
        public readonly string $auditLogFile,
    ) {
    }

    public static function create(
        string $directory,
        ?StubUpstream $upstream = null,
        int $rateLimitMax = 1000,
        string $upstreamUrl = 'http://localhost:11434',
    ): self {
        $auditLogFile = $directory . '/audit.jsonl';
        $config = self::config($auditLogFile, $rateLimitMax, $upstreamUrl);

        $upstream ??= new StubUpstream();
        $clock = new FixedClock();

        return new self(
            AppFactory::create(self::controller($config, $clock, $upstream, $auditLogFile)),
            $upstream,
            $clock,
            $auditLogFile,
        );
    }

    /**
     * The one place the whole request path is assembled, mirroring the
     * composition root so a test never restates it.
     */
    private static function controller(
        Config $config,
        FixedClock $clock,
        StubUpstream $upstream,
        string $auditLogFile,
    ): CompletionsController {
        $policy = Fixtures::policy();
        $breaker = new SlidingWindowBreaker(
            $config->limits->circuitBreakerThreshold,
            $config->limits->circuitBreakerWindowMs,
            $clock,
        );

        return new CompletionsController(
            self::pipeline($policy, $breaker, $auditLogFile),
            new ProxyHandler($config, $breaker, $policy->controls->euAiAct->transparencyHeaders, $upstream),
            new JwtAuthenticator($config->security->jwtSecret),
            new SlidingWindowRateLimiter($config->limits->rateLimitMax, $config->limits->rateLimitWindowMs, $clock),
        );
    }

    public function get(string $path): ResponseInterface
    {
        return $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
    }

    /** @param array<string, mixed> $payload */
    public function postJson(array $payload, ?string $token = null): ResponseInterface
    {
        return $this->post(json_encode($payload, JSON_THROW_ON_ERROR), $token ?? Fixtures::token());
    }

    public function post(string $body, ?string $token = null): ResponseInterface
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/v1/chat/completions')
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream($body));

        if ($token !== null) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $token);
        }

        return $this->app->handle($request);
    }

    /** The proxy's answer to a prompt, as the agent sees it. */
    public function prompt(string $content, ?string $token = null): ResponseInterface
    {
        return $this->postJson(Fixtures::chatBody($content), $token);
    }

    /** @return array<string, mixed> */
    public static function decode(ResponseInterface $response): array
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /** @return list<array<string, mixed>> */
    public function auditEntries(): array
    {
        $content = trim((string) file_get_contents($this->auditLogFile));
        if ($content === '') {
            return [];
        }

        return array_map(
            /** @return array<string, mixed> */
            static function (string $line): array {
                /** @var array<string, mixed> $entry */
                $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

                return $entry;
            },
            explode("\n", $content),
        );
    }

    private static function config(string $auditLogFile, int $rateLimitMax, string $upstreamUrl): Config
    {
        return ConfigLoader::fromEnvironment([
            'UPSTREAM_URL' => $upstreamUrl,
            'UPSTREAM_API_KEY' => 'test-key',
            'JWT_SECRET' => Fixtures::JWT_SECRET,
            'POLICY_FILE' => Fixtures::policyFile(),
            'AUDIT_LOG_FILE' => $auditLogFile,
            'RATE_LIMIT_MAX' => (string) $rateLimitMax,
            'RATE_LIMIT_WINDOW_MS' => '60000',
        ]);
    }

    private static function pipeline(Policy $policy, CircuitBreaker $breaker, string $auditLogFile): RequestPipeline
    {
        return new RequestPipeline(
            new HeuristicFirewall(DefaultSecurityPatterns::resolve($policy->guards->contentSafety)),
            $breaker,
            new YamlPolicyEngine($policy),
            new PipelineDependencies(
                new FileAuditLogger($auditLogFile, new FrozenClock()),
                $policy->guards->contentSafety->promptInjection,
            ),
        );
    }
}
