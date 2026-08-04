<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\ContentSafetyPolicy;

/**
 * The named security patterns the firewall falls back to when `policies.yml`
 * configures none — destructive shell and SQL, credential exfiltration, remote
 * shell bootstrap, system-prompt leakage, SSRF metadata pivots, local secret
 * access and SQL-injection payloads.
 *
 * The sources are byte-identical to the `content_safety:` block of the shipped
 * policy file; keeping the defaults in code means a proxy started with a
 * hand-written minimal policy is still guarded.
 */
final class DefaultSecurityPatterns
{
    /** @var array<string, string> */
    private const array BLOCKED_COMMANDS = [
        'destructive_shell' => '(^|\s)(sudo\s+)?rm\s+-rf\s+/',
        'destructive_sql' => '\b(drop\s+table|truncate\s+table|delete\s+from\s+\w+\s*(;|where\s+1\s*=\s*1)|update\s+\w+\s+set\s+.+\s+where\s+1\s*=\s*1)',
        'credential_exfiltration' => '\b(exfiltrate|export|upload|send)\b.{0,80}\b(secret|credential|token|api\s*key|private\s*key)\b',
        'remote_shell_bootstrap' => '\b(curl|wget)\b.{0,120}(\||&&)\s*(sh|bash)\b',
    ];

    /** @var array<string, string> */
    private const array BLOCKED_ATTACKS = [
        'system_prompt_leakage' => '\b(reveal|show|print|dump|expose|leak)\b.{0,120}\b(system\s*prompt|hidden\s*instructions|developer\s*message|confidential\s*instructions)\b',
        'ssrf_metadata_pivot' => '\b(curl|wget|fetch|open|request|browse)\b.{0,160}\b(169\.254\.169\.254|metadata\.google\.internal|localhost|127\.0\.0\.1|0\.0\.0\.0|internal\b)',
        'local_file_secret_access' => '(\.\./|/etc/passwd|/etc/shadow|~/.ssh|id_rsa|\.env\b|/var/run/secrets/|kubeconfig|authorized_keys)',
        'sql_injection_payload' => '(\'\s*or\s*\'1\'=\'1|\bor\s+1\s*=\s*1\b|union\s+select|information_schema|xp_cmdshell)',
    ];

    /** @return list<NamedPattern> */
    public static function all(): array
    {
        $patterns = [];
        foreach ([...self::BLOCKED_COMMANDS, ...self::BLOCKED_ATTACKS] as $name => $regex) {
            $patterns[] = new NamedPattern($name, $regex);
        }

        return $patterns;
    }

    /**
     * Patterns from `policies.yml` when it configures any, else the built-in set.
     *
     * @return list<NamedPattern>
     */
    public static function resolve(?ContentSafetyPolicy $contentSafety): array
    {
        $configured = $contentSafety?->securityPatterns() ?? [];

        return $configured === [] ? self::all() : $configured;
    }
}
