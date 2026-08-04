<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * The LLM seam — the one place this example can talk to a model.
 *
 * An MCP tool must never fail because of a flaky network call, so the contract
 * has three arms and exactly one observable outcome:
 *
 *   - no `OPENROUTER_API_KEY`   -> {@see TemplateSummarizer}, deterministic;
 *   - key set, call succeeds    -> the model's one-sentence summary;
 *   - key set, call throws      -> {@see TemplateSummarizer} again, never an exception.
 */
interface TelemetrySummarizer
{
    /** One short factual sentence describing the record. Never throws. */
    public function summarize(TelemetryFacts $facts): string;
}
