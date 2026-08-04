<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Exception;

use Throwable;

/**
 * Marker for every error this example raises on purpose.
 *
 * One marker per example (Appendix E.2) means a caller can write a single
 * `catch (ComplianceProxyException $e)` and know it is catching *our* failures
 * rather than swallowing a genuine bug from somewhere else.
 *
 * An interface rather than an abstract base class: the concrete exceptions
 * extend the SPL type that describes them (`RuntimeException`), so a caller
 * catching either one still works, and the hierarchy stays two levels deep.
 */
interface ComplianceProxyException extends Throwable
{
}
