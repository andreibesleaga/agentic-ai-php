<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor\Exception;

/**
 * The `message/stream` call was rejected (a 401 from the bearer gate is the
 * common one), the stream ended without reaching a terminal state, or the
 * Vendor process could not be started.
 */
final class StreamFailedException extends \RuntimeException implements ConciergeVendorException
{
}
