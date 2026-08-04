<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Application\RequestPipeline;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use Psr\Container\ContainerInterface;
use Slim\App;

/**
 * The assembled proxy: the config it was built from, the loaded policy, the
 * guard chain and the HTTP app.
 *
 * A plain holder returned by {@see ProxyBuilder}, so the composition root and
 * the integration tests can reach for either the pipeline (to judge a request
 * without HTTP) or the app (to drive a real PSR-7 request) without rebuilding
 * the stack twice.
 */
final readonly class ProxyStack
{
    /** @param App<ContainerInterface|null> $app */
    public function __construct(
        public Config $config,
        public Policy $policy,
        public RequestPipeline $pipeline,
        public App $app,
    ) {
    }
}
