<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

use OpenAI\Contracts\ClientContract;
use OpenAI\Factory;

/**
 * The live half of the LLM seam: one `chat/completions` call, with the
 * TypeScript original's model, system prompt and user prompt verbatim.
 *
 * `lib/agent/nodes.ts` reaches the model through the Vercel AI SDK
 * (`generateText({ model: openai('gpt-4o'), system, prompt })`). There is no
 * Vercel AI SDK for PHP; `openai-php/client` is already a dependency of this
 * repo and speaks the same endpoint, so no micro-client is vendored here.
 *
 * The third arm of the seam lives in {@see self::summarize()}: a key that is
 * set but a call that fails returns the *same* deterministic paragraph the
 * keyless run produces. The audit degrades; it never crashes and never leaks a
 * provider error into the transcript.
 */
final class OpenAiLlm implements RiskLlm
{
    /** The TypeScript original's model id. */
    public const DEFAULT_MODEL = 'gpt-4o';

    /** `lib/agent/nodes.ts`, character for character. */
    public const SYSTEM_PROMPT = 'You are a Senior CISO Auditor. Evaluate the vendor risk and '
        . 'provide a numeric risk score between 0 and 100, where 100 is maximum risk.';

    private const MAX_TOKENS = 512;

    private readonly ClientContract $client;

    public function __construct(
        private readonly TemplateLlm $fallback,
        string $apiKey = '',
        ?ClientContract $client = null,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {
        $this->client = $client ?? (new Factory())->withApiKey($apiKey)->make();
    }

    public function isLive(): bool
    {
        return true;
    }

    /** @param list<string> $complianceGaps */
    public function summarize(array $complianceGaps, ?string $breachNews): string
    {
        try {
            $response = $this->client->chat()->create([
                'model' => $this->model,
                'max_tokens' => self::MAX_TOKENS,
                'messages' => [
                    ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                    ['role' => 'user', 'content' => $this->buildPrompt($complianceGaps, $breachNews)],
                ],
            ]);
            $choice = $response->choices[0] ?? null;
            $text = trim($choice?->message->content ?? '');
        } catch (\Throwable) {
            // Deliberately broad, and deliberately silent: this is the seam's
            // documented third arm, not a swallowed bug. Any provider failure
            // must produce byte-identical output to the offline run.
            return $this->fallback->summarize($complianceGaps, $breachNews);
        }

        return $text === '' ? $this->fallback->summarize($complianceGaps, $breachNews) : $text;
    }

    /**
     * The TypeScript original's user prompt, character for character.
     *
     * @param list<string> $complianceGaps
     */
    public function buildPrompt(array $complianceGaps, ?string $breachNews): string
    {
        return sprintf(
            "Compliance gaps: %s.\nRecent breach news: %s.\n"
            . 'Provide the risk score as a plain integer (e.g. "Risk Score: 72") '
            . 'followed by a brief justification.',
            implode('; ', $complianceGaps),
            $breachNews ?? 'None found.',
        );
    }
}
