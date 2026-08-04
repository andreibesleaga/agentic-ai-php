<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\MonotonicClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\SystemClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\HttpFactory;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\ProxyHandler;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;

/**
 * Wires domain → infrastructure → application → HTTP, exactly once.
 *
 * Read this class top to bottom and you have the whole system. Note the one
 * shared object: the circuit breaker instance handed to both the pipeline (which
 * refuses requests while it is open) and the proxy handler (which reports the
 * failures that open it). Two instances would produce a breaker that trips and a
 * gate that never notices.
 */
final class ProxyBuilder
{
    public static function build(
        Config $config,
        Policy $policy,
        ClientInterface $httpClient,
        ?ClockInterface $auditClock = null,
    ): ProxyStack {
        $breaker = new SlidingWindowBreaker(
            $config->limits->circuitBreakerThreshold,
            $config->limits->circuitBreakerWindowMs,
            new MonotonicClock(),
        );

        $pipeline = GuardFactory::pipeline(
            $policy,
            $breaker,
            $config->runtime->auditLogFile,
            $auditClock ?? new SystemClock(),
        );

        $proxyHandler = new ProxyHandler(
            $config,
            $breaker,
            $policy->controls->euAiAct->transparencyHeaders,
            $httpClient,
        );

        return new ProxyStack($config, $policy, $pipeline, HttpFactory::create($config, $pipeline, $proxyHandler));
    }
}
