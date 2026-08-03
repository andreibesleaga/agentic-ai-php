<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Support;

use AgenticAi\Ch02\AgentConsole\ConnectivityProbe;

/**
 * A connectivity answer decided in advance, plus the option to blow up — which
 * is how the suite proves that a misbehaving probe is reported as data rather
 * than crashing the console.
 */
final readonly class FakeProbe implements ConnectivityProbe
{
    public function __construct(
        private bool $reachable,
        private bool $throws = false,
    ) {
    }

    public function isReachable(string $host): bool
    {
        if ($this->throws) {
            throw new \RuntimeException("connection timed out: {$host}");
        }

        return $this->reachable;
    }
}
