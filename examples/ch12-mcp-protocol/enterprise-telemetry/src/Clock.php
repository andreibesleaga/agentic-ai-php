<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The injectable clock — the only source of `lastSeenAt`.
 *
 * The TypeScript original's one non-deterministic value was
 * `new Date().toISOString()`, called inline inside the mock backend. Pushing it
 * behind an interface is what lets a test assert the *whole* JSON payload the
 * tool returns rather than everything-except-one-field.
 */
interface Clock
{
    /** An ISO-8601 UTC instant, e.g. `2026-01-15T09:30:00Z`. */
    public function nowIso(): string;
}
