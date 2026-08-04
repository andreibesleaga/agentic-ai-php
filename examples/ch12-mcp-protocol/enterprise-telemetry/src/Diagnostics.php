<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The rule stdio transport imposes, made into an object: **diagnostics go to
 * STDERR, never STDOUT.**
 *
 * Under stdio, STDOUT carries newline-framed JSON-RPC and nothing else — a
 * single stray `echo` in a tool handler corrupts the stream and the host's
 * parser gives up mid-session. The TypeScript original states the same rule as
 * a comment next to `console.error`; here the stream is a constructor argument
 * so a test can read the diagnostics back instead of leaking them into the
 * test runner's own output.
 */
final class Diagnostics
{
    /** @var resource */
    private $stream;

    /** @param resource $stream */
    public function __construct($stream)
    {
        $this->stream = $stream;
    }

    public static function toStderr(): self
    {
        return new self(\STDERR);
    }

    public function write(string $message): void
    {
        fwrite($this->stream, $message . "\n");
    }
}
