<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

/**
 * The validated environment, read once at the entry point and passed down.
 *
 * Nothing deeper in the stack ever touches `$_ENV` or `getenv()` — that is what
 * makes every layer testable without an environment, and what keeps the domain
 * free of the outside world.
 *
 * The TypeScript original is one flat zod object with fourteen fields. Grouping
 * them into four typed sections is a PHP-side consequence of this repository's
 * complexity budget (no constructor over four parameters, no class over twelve
 * fields) and it reads better at the call site: `$config->limits->rateLimitMax`
 * says which subsystem a knob belongs to.
 */
final readonly class Config
{
    public function __construct(
        public UpstreamConfig $upstream,
        public RuntimeConfig $runtime,
        public SecurityPosture $security,
        public GuardLimits $limits,
    ) {
    }
}
