<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * Parsed `bin/main.php` arguments. A three-field record instead of three loose
 * locals, so {@see AuditCli::audit()} has one parameter rather than three.
 */
final readonly class CliOptions
{
    public function __construct(
        public string $vendorUrl,
        public bool $approve,
        public bool $json,
    ) {
    }
}
