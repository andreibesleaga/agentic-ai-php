<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Application\RequestPipeline;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\MonotonicClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use Psr\Container\ContainerInterface;
use Slim\App;

/**
 * Wires the HTTP edge: authenticator, rate limiter, route controller, app.
 *
 * The same three arguments the TypeScript `buildServer({ config, pipeline,
 * proxyHandler })` takes, for the same reason — everything else at this layer is
 * derived from the config and has no test seam of its own.
 */
final class HttpFactory
{
    /** @return App<ContainerInterface|null> */
    public static function create(Config $config, RequestPipeline $pipeline, ProxyHandler $proxyHandler): App
    {
        $rateLimiter = new SlidingWindowRateLimiter(
            $config->limits->rateLimitMax,
            $config->limits->rateLimitWindowMs,
            new MonotonicClock(),
        );

        return AppFactory::create(new CompletionsController(
            $pipeline,
            $proxyHandler,
            new JwtAuthenticator($config->security->jwtSecret),
            $rateLimiter,
        ));
    }
}
