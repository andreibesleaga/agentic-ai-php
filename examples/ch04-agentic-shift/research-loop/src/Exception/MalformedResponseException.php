<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Exception;

/**
 * The Anthropic wire payload did not match the shape this example relies on.
 *
 * Thrown at the HTTP boundary — never deeper — so that no `mixed` from
 * `json_decode()` ever reaches the loop. This is the failure the vendored
 * client exists to make explicit.
 */
final class MalformedResponseException extends \RuntimeException implements ResearchLoopError
{
}
