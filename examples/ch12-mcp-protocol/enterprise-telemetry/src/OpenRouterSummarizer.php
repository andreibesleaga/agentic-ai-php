<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

use OpenAI\Contracts\ClientContract;

/**
 * The live arm of the seam: `openai-php/client` pointed at OpenRouter's
 * OpenAI-shaped surface, exactly as ch03, ch10 and ch14 configure it. The
 * TypeScript original hand-rolled the same call with `fetch`.
 *
 * Any provider failure degrades to `$fallback`. That broad `catch` is
 * deliberate, not sloppy: a 429, a rejected key and a truncated body are all
 * "no usable sentence", and none of them is a reason for an MCP tool call to
 * come back as an error the model then has to reason about.
 */
final class OpenRouterSummarizer implements TelemetrySummarizer
{
    /** OpenAI-compatible base URL; the SDK appends `/chat/completions`. */
    public const string OPENROUTER_BASE_URL = 'https://openrouter.ai/api/v1';

    public const string DEFAULT_MODEL = 'anthropic/claude-haiku-4.5';

    private const int MAX_TOKENS = 80;

    public function __construct(
        private readonly ClientContract $sdk,
        private readonly TelemetrySummarizer $fallback,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {
    }

    public function summarize(TelemetryFacts $facts): string
    {
        try {
            $response = $this->sdk->chat()->create([
                'model' => $this->model,
                'max_tokens' => self::MAX_TOKENS,
                'messages' => [['role' => 'user', 'content' => self::buildPrompt($facts)]],
            ]);
            $text = trim($response->choices[0]->message->content ?? '');
        } catch (\Throwable) {
            // Arm 3 of the offline-fallback seam: the same deterministic output
            // as arm 1, and the provider's error text never reaches the model.
            return $this->fallback->summarize($facts);
        }

        return $text !== '' ? $text : $this->fallback->summarize($facts);
    }

    /** Reproduced verbatim from the TypeScript original's `summarizeTelemetry`. */
    public static function buildPrompt(TelemetryFacts $facts): string
    {
        $billing = $facts->billing instanceof Billing
            ? \sprintf(' Billing: %d %s MRR.', $facts->billing->mrr, $facts->billing->currency)
            : '';

        return "Write one short factual sentence summarising this customer's telemetry. "
            . \sprintf(
                'Customer ID: %s. Plan: %s. Active seats: %d. Last seen: %s.',
                $facts->customerId,
                $facts->plan,
                $facts->activeSeats,
                $facts->lastSeenAt,
            )
            . $billing
            . ' No preamble, no quotes.';
    }
}
