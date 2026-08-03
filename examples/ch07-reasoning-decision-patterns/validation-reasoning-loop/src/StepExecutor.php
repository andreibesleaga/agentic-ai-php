<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Runs an admitted plan step by step, capturing a per-step failure rather than
 * letting it escape.
 *
 * A step's signature is added to `$recent` only **after** it succeeds — that is
 * what makes the redundant-call rule mean "already done", not "already
 * attempted", and it matches the TypeScript original's ordering exactly.
 */
final readonly class StepExecutor
{
    public function __construct(
        private ToolDispatcher $dispatcher,
        private ReflectionWriter $reflections,
    ) {
    }

    /** @param array<string,true> $recent mutated in place as steps succeed */
    public function execute(string $goal, Plan $plan, int $iteration, array &$recent): LoopSuccess|LoopFailure
    {
        $results = [];

        foreach ($plan->steps as $step) {
            try {
                $result = $this->dispatcher->dispatch($step);
            } catch (\Throwable $error) {
                // Deliberately broad: a tool is arbitrary third-party code, and
                // the whole point of §7.11's fifth primitive is that its failure
                // becomes a memory rather than a stack trace.
                $this->reflections->recordStepFailure($goal, $plan, $step, $error->getMessage());

                return new LoopFailure($error->getMessage(), $iteration, $results);
            }

            $recent[$step->signature()] = true;
            $results[] = $result;
        }

        return new LoopSuccess($plan, $results, $iteration);
    }

    /**
     * The loop hit its iteration ceiling without ever admitting a plan. Record
     * why — an unproductive run is still worth remembering — and report it.
     */
    public function abandon(string $goal, int $maxIterations, ?Rejection $prior): LoopFailure
    {
        $this->reflections->recordExhaustion($goal, $maxIterations, $prior);

        return new LoopFailure($prior?->reason->value ?? 'unknown', $maxIterations, rejection: $prior);
    }
}
