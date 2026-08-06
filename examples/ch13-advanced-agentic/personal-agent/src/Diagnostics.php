<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The rule stdio transport imposes, made into an object: **diagnostics go to
 * STDERR, never STDOUT.**
 *
 * Under stdio, STDOUT carries newline-framed JSON-RPC and nothing else. A
 * single stray `echo` inside a tool handler corrupts the stream and the host's
 * parser gives up mid-session — a failure that looks like a protocol bug and is
 * really a `var_dump` someone forgot. The stream is a constructor argument so a
 * test can read the diagnostics back instead of spraying them over the runner's
 * own output.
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
