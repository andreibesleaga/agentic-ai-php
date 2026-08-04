<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Exception;

use RuntimeException;

/**
 * The environment does not describe a runnable proxy — a required value is
 * missing, a numeric bound is violated, or only half of a TLS pair was given.
 *
 * The TypeScript original raises the equivalent from `zod`'s `parse()`.
 */
final class InvalidConfigurationException extends RuntimeException implements ComplianceProxyException
{
}
