<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Exception;

use RuntimeException;

/**
 * `policies.yml` is missing, unreadable, or does not describe a policy.
 *
 * Always fatal at startup: a proxy that cannot say what the rules are must not
 * accept traffic, because "no rules loaded" would silently mean "everything
 * allowed".
 */
final class InvalidPolicyException extends RuntimeException implements ComplianceProxyException
{
}
