<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The deterministic fallback, and the whole offline mode.
 *
 * The sentence is reproduced verbatim from the TypeScript original's
 * `templateSummary()` — offline runs and every offline test assert on exactly
 * this string, so it reads no clock and draws no randomness.
 */
final class TemplateSummarizer implements TelemetrySummarizer
{
    public function summarize(TelemetryFacts $facts): string
    {
        return \sprintf(
            'Customer %s is on the %s plan with %d active seats.',
            $facts->customerId,
            $facts->plan,
            $facts->activeSeats,
        );
    }
}
