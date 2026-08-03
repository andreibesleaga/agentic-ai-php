<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Ch7 §7.11 — the Validation Reasoning Loop:
 * **propose → validate → score → execute → reflect.**
 *
 * This is the Chapter 4 ReAct loop with two gates bolted in front of execution.
 * Nothing a proposer suggests touches a tool until a typed schema, a symbolic
 * constraint validator and a numeric quality score have all cleared it — and
 * every rejection that ends the run becomes a durable reflection in the
 * (vendored) Chapter 6 Experience Buffer instead of being thrown away.
 *
 * The whole loop is eleven lines because the three gates live in
 * {@see PlanGate}, execution lives in {@see StepExecutor}, and memory lives in
 * {@see ReflectionWriter}. The TypeScript original inlines all of it in one
 * function; splitting it is what keeps each piece independently testable and
 * each file readable in one pass.
 *
 * **Synchronous.** The TypeScript and Python versions are `async` because their
 * dispatchers are; PHP has no ambient event loop and this loop is strictly
 * sequential anyway — every step waits for the previous one — so async here
 * would be ceremony with no concurrency behind it.
 */
final readonly class ReasoningLoop
{
    public function __construct(
        private Proposer $proposer,
        private PlanGate $gate,
        private StepExecutor $executor,
        private LoopSettings $settings,
    ) {
    }

    public function run(string $goal): LoopResult
    {
        /** @var array<string,true> $recent signatures of calls already made this run */
        $recent = [];
        $prior = null;

        for ($iteration = 1; $iteration <= $this->settings->maxIterations; $iteration++) {
            $admitted = $this->gate->admit($this->proposer->propose($goal, $prior), $recent);

            if ($admitted instanceof Rejection) {
                $prior = $admitted;
                continue;
            }

            return $this->executor->execute($goal, $admitted, $iteration, $recent);
        }

        return $this->executor->abandon($goal, $this->settings->maxIterations, $prior);
    }
}
