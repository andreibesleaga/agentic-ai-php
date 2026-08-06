<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/** What a PSR-18 client throws when the socket never opened. */
final class TransportFailure extends RuntimeException implements ClientExceptionInterface
{
}
