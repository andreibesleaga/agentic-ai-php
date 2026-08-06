<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7.4 — the hybrid orchestrator loop.
 *
 * The shape is the manuscript skeleton, with one addition: §16.7.1 acceptance
 * criterion (d) — "on exhaustion, write a reflection to the §6.4 Experience
 * Buffer" — is realised by calling {@see ReflectionWriter::write()} before
 * returning either exhaustion result.
 *
 * "Hybrid" is the point of the whole chapter, and it is these two branches: a
 * `tool` step goes out as a **typed, schema-validated MCP call** — auditable,
 * argument-checked, replayable — while an `exec` step goes into a **sandbox**,
 * because it is arbitrary code nobody can validate in advance. A production
 * agent needs both, and needs to know which one it is doing.
 *
 * The loop's contract, unchanged from the TypeScript:
 *
 *  - the budget is checked at the **top** of an iteration, so the turn that
 *    overspends still finishes and the *next* one is the one that stops;
 *  - a proposal that fails {@see Plan::safeParse()} costs an iteration and
 *    leaves `{"rejected": "schema"}` in the trace — it never reaches a
 *    collaborator;
 *  - the first iteration that executes at least one step wins, and the run ends
 *    successfully. This loop plans and then acts once; it is not a ReAct loop.
 */
final readonly class HybridOrchestrator
{
    public function __construct(private ReflectionWriter $reflections)
    {
    }

    public function run(string $goal, HybridContext $context): HybridResult
    {
        $state = new RunState();

        for ($index = 0; $index < $context->limits->maxIter; ++$index) {
            $state->iterations = $index + 1;
            if ($state->spent >= $context->limits->budgetTokens) {
                return $this->recorded($goal, ExhaustionReason::BudgetExhausted, $state);
            }

            $proposal = $context->planner->propose($goal, $state->trace);
            $state->spent += $proposal->tokensUsed;

            $plan = Plan::safeParse($proposal->candidate);
            if ($plan === null) {
                $state->record(['rejected' => 'schema']);
                continue;
            }

            if ($this->dispatch($plan, $context, $state) > 0) {
                return HybridResult::completed($state->trace, $state->iterations, $state->spent);
            }
        }

        return $this->recorded($goal, ExhaustionReason::IterationCap, $state);
    }

    /**
     * Dispatch every step of `$plan`, returning how many actually ran.
     *
     * A step whose shape contradicts its own `kind` — a `tool` step with no tool
     * name, an `exec` step with no command — is rejected into the trace and runs
     * nothing. The sandbox and the MCP server only ever see well-formed work.
     */
    private function dispatch(Plan $plan, HybridContext $context, RunState $state): int
    {
        $executed = 0;

        foreach ($plan->steps as $step) {
            if ($step->kind === StepKind::Exec && $step->command !== null) {
                $result = $context->sandbox->exec($step->command);
                $state->spent += $result->tokensUsed;
                $state->record(['exec' => $step->command, 'result' => $result->toArray()]);
                ++$executed;
                continue;
            }

            if ($step->kind === StepKind::Tool && $step->tool !== null) {
                $args = $step->args ?? [];
                $state->record([
                    'tool' => $step->tool,
                    'args' => $args,
                    'result' => $context->mcp->callTool($step->tool, $args),
                ]);
                ++$executed;
                continue;
            }

            $state->record(['rejected' => 'step-shape', 'step' => $step->toArray()]);
        }

        return $executed;
    }

    /** §16.7.1 (d): every exhaustion path leaves a reflection behind. */
    private function recorded(string $goal, ExhaustionReason $reason, RunState $state): HybridResult
    {
        $result = HybridResult::exhausted($reason, $state->trace, $state->iterations, $state->spent);
        $this->reflections->write($goal, $result);

        return $result;
    }
}
