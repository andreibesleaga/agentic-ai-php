<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Unit;

use AgenticAi\Ch12\EnterpriseTelemetry\Diagnostics;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The STDERR discipline, in isolation. */
final class DiagnosticsTest extends TestCase
{
    #[Test]
    public function it_writes_one_newline_terminated_line_per_message(): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);

        $diagnostics = new Diagnostics($stream);
        $diagnostics->write('first');
        $diagnostics->write('second');

        rewind($stream);
        self::assertSame("first\nsecond\n", stream_get_contents($stream));
    }
}
