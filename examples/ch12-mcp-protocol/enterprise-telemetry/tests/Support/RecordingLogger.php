<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support;

use Psr\Log\AbstractLogger;

/**
 * A PSR-3 sink for the client transport.
 *
 * The SDK's stdio client reads the child's STDERR and republishes it as a debug
 * log record rather than exposing the pipe, so this is how the e2e test proves
 * the server's diagnostics really went to STDERR and not into the JSON-RPC
 * stream on STDOUT.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<string> */
    private array $lines = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $output = $context['output'] ?? null;

        $this->lines[] = \sprintf('[%s] ', is_string($level) ? $level : 'log')
            . (string) $message
            . (is_string($output) ? ' ' . $output : '');
    }

    public function transcript(): string
    {
        return implode("\n", $this->lines);
    }
}
