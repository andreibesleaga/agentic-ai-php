<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;

/**
 * §14.6 / §14.9 — the Verifier Agent.
 *
 * "Different family on purpose" (§14.6.2, Byzantine consensus) is anchored at
 * three layers in this port: a different interface ({@see VerifierClient} vs
 * the loop's `AgentClient`), a different wire protocol (Anthropic Messages vs
 * OpenAI chat completions, through a different HTTP stack), and a different
 * model family on OpenRouter (`openai/gpt-4o-mini` by default while the loop
 * runs `google/gemini-2.5-flash`). A checker that shares its failure modes
 * with the thing it checks is not a check.
 *
 * The verdict parsing is deliberately **total**: PASS, `REJECT: <reason>`,
 * anything else, and an empty body all produce a {@see VerifierVerdict}. A
 * misbehaving verifier degrades to a deterministic reject; it never raises,
 * because an exception here would be a fifth failure mode the guardrails do
 * not know about.
 */
final class Verifier
{
    public const string PASS_REASON = 'verifier-pass';

    public const string EMPTY_REASON = 'empty';

    private const string REJECT_PREFIX = '/^REJECT:\s*/i';

    public function __construct(
        private readonly VerifierClient $client,
        private readonly Tracer $tracer,
        private readonly Config $config = new Config(),
    ) {
    }

    public function verify(string $goal, string $candidate): VerifierVerdict
    {
        $model = $this->config->verifierModel();
        $span = $this->tracer->start('verifier.check');
        $span->setAttribute('gen_ai.system', 'openrouter')
            ->setAttribute('gen_ai.operation.name', 'chat')
            ->setAttribute('gen_ai.request.model', $model);

        try {
            $text = trim($this->client->judge($model, $this->prompt($goal, $candidate)));

            if (str_starts_with($text, 'PASS')) {
                $span->setAttribute('verifier.verdict', 'pass');

                return new VerifierVerdict(true, self::PASS_REASON);
            }

            $reason = preg_replace(self::REJECT_PREFIX, '', $text) ?? $text;
            $span->setAttribute('verifier.verdict', 'reject')
                ->setAttribute('verifier.reason', $reason === '' ? self::EMPTY_REASON : $reason);

            return new VerifierVerdict(false, $reason === '' ? self::EMPTY_REASON : $reason);
        } finally {
            $span->end();
        }
    }

    /** The prompt from the TypeScript original, verbatim. */
    public function prompt(string $goal, string $candidate): string
    {
        return "Goal: {$goal}\n"
            . "Candidate: {$candidate}\n"
            . "Reply ONLY 'PASS' or 'REJECT: <reason>'.";
    }
}
