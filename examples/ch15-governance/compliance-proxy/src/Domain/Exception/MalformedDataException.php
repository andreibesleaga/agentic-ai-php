<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Exception;

use RuntimeException;

/**
 * Decoded input did not have the shape the reader demanded.
 *
 * Raised by {@see \AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader} at
 * every decode boundary — JSON request bodies, the YAML policy file, JWT
 * payloads. Callers translate it: a bad policy file is fatal, a bad request body
 * is a `400`.
 */
final class MalformedDataException extends RuntimeException implements ComplianceProxyException
{
}
