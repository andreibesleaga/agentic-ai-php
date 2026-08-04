<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidConfigurationException;

/**
 * How TLS reaches this process.
 *
 * Two mutually acceptable answers: a reverse proxy terminates it in front and
 * the operator attests to that with `AGENT_TLS_TERMINATED=true`, or a key and
 * certificate are configured and the listener terminates it itself. Half a pair
 * is a configuration error, not a default — that is exactly the mistake a
 * security-posture check exists to catch.
 */
final readonly class TlsSettings
{
    public const string PAIR_MESSAGE = 'TLS_KEY_FILE and TLS_CERT_FILE must be set together';

    public function __construct(
        public bool $agentTlsTerminated,
        public ?string $keyFile = null,
        public ?string $certFile = null,
    ) {
        if (($this->keyFile === null) !== ($this->certFile === null)) {
            throw new InvalidConfigurationException(self::PAIR_MESSAGE);
        }
    }

    /** True when this process terminates TLS itself instead of sitting behind a proxy. */
    public function hasDirectListener(): bool
    {
        return $this->keyFile !== null && $this->certFile !== null;
    }
}
