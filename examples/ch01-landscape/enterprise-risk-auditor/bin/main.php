<?php

declare(strict_types=1);

/**
 * ch01 enterprise-risk-auditor runner.
 *
 *   php bin/main.php                                          audit acme.com, approve
 *   php bin/main.php --vendor-url https://northwind-secure.example
 *   php bin/main.php --decision reject
 *   php bin/main.php --json
 *
 * Offline by default: no keys, no network, no cost. Set any of
 * OPENAI_API_KEY / TAVILY_API_KEY / FIRECRAWL_API_KEY (see .env.example) and
 * only that stage goes live — identical code, identical output shape.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch01\EnterpriseRiskAuditor\AuditCli;
use AgenticAi\Ch01\EnterpriseRiskAuditor\AuditFactory;

/**
 * Reads this example's own .env if one exists, mirroring the TypeScript's
 * `.env.local`. Values already in the real environment always win, and an
 * absent file is a silent no-op — offline mode needs no file at all.
 *
 * @return array<string, string>
 */
$loadEnv = static function (string $file): array {
    $env = getenv();
    if (!is_file($file)) {
        return $env;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $env[trim($name)] ??= trim($value);
    }

    return $env;
};

$factory = new AuditFactory($loadEnv(__DIR__ . '/../.env'), __DIR__ . '/../fixtures');

/** @var list<string> $arguments */
$arguments = array_slice($argv, 1);

exit((new AuditCli($factory))->run($arguments));
