<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/** The production {@see Output}: a PHP stream, usually `STDOUT` or `STDERR`. */
final class StreamOutput implements Output
{
    /** @var resource */
    private $stream;

    /** @param resource $stream */
    public function __construct($stream)
    {
        $this->stream = $stream;
    }

    public function write(string $text): void
    {
        fwrite($this->stream, $text);
    }
}
