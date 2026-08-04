<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor\Exception;

/**
 * Discovery failed: the Agent Card could not be fetched or parsed, or it does
 * not advertise what the Concierge needs (the `inventory_check` skill and a
 * JSON-RPC interface). Raised before any task is ever sent.
 */
final class DiscoveryFailedException extends \RuntimeException implements ConciergeVendorException
{
}
