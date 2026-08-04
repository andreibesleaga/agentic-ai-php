<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * What the proxy did with a request. The string values are the on-disk audit
 * values from the TypeScript original and must not change — an audit file
 * written by either implementation is read by both.
 */
enum AuditAction: string
{
    case Forwarded = 'forwarded';
    case Blocked = 'blocked';
}
