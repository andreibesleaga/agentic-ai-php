<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/**
 * What `pii.action` in `policies.yml` asks for.
 *
 * Only `block` is implemented — the TypeScript original declares `redact` and
 * `warn` in its type but never branches on them either. They are kept in the
 * enum so an operator who writes `action: redact` gets a policy that loads and
 * a proxy that visibly does not block, rather than a startup crash.
 */
enum PiiAction: string
{
    case Block = 'block';
    case Redact = 'redact';
    case Warn = 'warn';
}
