<?php

declare(strict_types=1);

/**
 * Shared bootstrap for this example's entry points.
 *
 * The autoloader and the paths the composition root owns, in one place, so
 * `bin/main.php`, `public/index.php` and `scripts/generate-token.php` agree on
 * where `policies.yml` and the audit log live.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Environment;

/** The example root — `policies.yml` and a local `.env` sit here. */
const COMPLIANCE_PROXY_ROOT = __DIR__ . '/..';

/**
 * Reads the environment, then fills in the two paths the entry point owns.
 *
 * The TypeScript original defaults both to the current directory because it is
 * always started from the example folder; this repository is driven from the
 * repo root, so the defaults resolve next to this file instead.
 *
 * @return array<string, string|null>
 */
function compliance_proxy_environment(): array
{
    $env = Environment::read(COMPLIANCE_PROXY_ROOT);

    if (($env['POLICY_FILE'] ?? '') === '') {
        $env['POLICY_FILE'] = COMPLIANCE_PROXY_ROOT . '/policies.yml';
    }
    if (($env['AUDIT_LOG_FILE'] ?? '') === '') {
        $env['AUDIT_LOG_FILE'] = COMPLIANCE_PROXY_ROOT . '/audit.jsonl';
    }

    return $env;
}

/**
 * True when real credentials are present; false means the offline demo.
 *
 * @param array<string, string|null> $env
 */
function compliance_proxy_has_credentials(array $env): bool
{
    return ($env['UPSTREAM_API_KEY'] ?? '') !== '' && ($env['JWT_SECRET'] ?? '') !== '';
}
