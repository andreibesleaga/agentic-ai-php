<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Gate 3 — meta-cognitive scoring (§7.8 step 4). The TypeScript original's
 * `score()`.
 *
 * The score is required-tool coverage: the fraction of the tools the task
 * demands that the plan actually calls. It is deliberately crude. The lesson is
 * that a numeric self-assessment gate sits between "the plan is legal" and "the
 * plan runs" — not that this particular metric is the right one for your task.
 */
final readonly class PlanScorer
{
    /** @param list<string> $required @return float in [0, 1]; 1 when nothing is required */
    public function score(Plan $plan, array $required): float
    {
        if ($required === []) {
            return 1.0;
        }

        $tools = $plan->tools();
        $covered = count(array_filter(
            $required,
            static fn (string $tool): bool => in_array($tool, $tools, true),
        ));

        return $covered / count($required);
    }
}
