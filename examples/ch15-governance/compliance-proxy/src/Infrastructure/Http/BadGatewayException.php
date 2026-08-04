<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\ComplianceProxyException;
use RuntimeException;

/**
 * The upstream answered with something the proxy refuses to relay. Always a 502.
 *
 * Refusing is the security behaviour: an HTML error page or a truncated body
 * relayed to an agent as if it were a completion is how a captive portal or a
 * misrouted request becomes model input.
 */
final class BadGatewayException extends RuntimeException implements ComplianceProxyException
{
    public const int STATUS_CODE = 502;
    public const string ERROR_CODE = 'BadGateway';
}
