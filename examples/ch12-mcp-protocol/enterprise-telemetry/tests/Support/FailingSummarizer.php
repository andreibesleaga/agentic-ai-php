<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support;

use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryFacts;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetrySummarizer;

/**
 * A summariser that always fails — the only way to reach the handler's in-band
 * error branch, since every shipped summariser degrades instead of throwing.
 */
final readonly class FailingSummarizer implements TelemetrySummarizer
{
    public const string MESSAGE = 'telemetry backend unavailable';

    public function summarize(TelemetryFacts $facts): string
    {
        throw new \RuntimeException(self::MESSAGE);
    }
}
