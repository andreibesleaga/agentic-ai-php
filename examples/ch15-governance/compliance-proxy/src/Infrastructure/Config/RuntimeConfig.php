<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

/** Where the proxy listens, and the two files it owns. */
final readonly class RuntimeConfig
{
    public function __construct(
        public int $port,
        public string $policyFile,
        public string $auditLogFile,
    ) {
    }
}
