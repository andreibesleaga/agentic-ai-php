<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7.4 — the typed plan structure the LLM must produce.
 *
 * The TypeScript writes `PlanSchema = z.object({ steps: z.array(StepSchema).min(1) })`
 * and the orchestrator runs every proposal through `PlanSchema.safeParse`. This
 * class is that boundary: nothing the model emits reaches the sandbox or the MCP
 * server until it has become a `Plan`, and a proposal that cannot become one is
 * simply rejected into the trace so the loop can iterate.
 *
 * Hand-written on purpose. A JSON-Schema library would validate the same shape,
 * but §16.7.4's lesson *is* the validation boundary — hiding it behind a
 * dependency would hide the thing the chapter is about.
 */
final readonly class Plan
{
    /** @param non-empty-list<Step> $steps */
    private function __construct(public array $steps)
    {
    }

    /**
     * Zod's `safeParse`: the parsed plan, or `null` when the candidate does not
     * match. Never throws — a malformed proposal is data, not a failure.
     */
    public static function safeParse(mixed $candidate): ?self
    {
        if (!is_array($candidate) || !isset($candidate['steps']) || !is_array($candidate['steps'])) {
            return null;
        }

        $steps = [];
        foreach ($candidate['steps'] as $rawStep) {
            $step = Step::safeParse($rawStep);
            if ($step === null) {
                return null;
            }
            $steps[] = $step;
        }

        // `.min(1)` — an empty plan is not a plan.
        return $steps === [] ? null : new self($steps);
    }
}
