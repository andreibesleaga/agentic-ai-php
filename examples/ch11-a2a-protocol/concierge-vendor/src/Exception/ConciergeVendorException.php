<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor\Exception;

/**
 * Marker for every failure this example raises on its own behalf, so a caller
 * can write one `catch` for "the A2A exchange went wrong" without catching
 * unrelated runtime errors.
 *
 * An interface rather than an abstract base class: the concrete exceptions then
 * extend the SPL class that describes them best and still answer to one type.
 */
interface ConciergeVendorException extends \Throwable
{
}
