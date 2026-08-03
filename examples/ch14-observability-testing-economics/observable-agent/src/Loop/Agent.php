<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

use AgenticAi\Ch14\ObservableAgent\Tracing\Span;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use AgenticAi\Ch14\ObservableAgent\Verification\Verifier;

/**
 * §14.9 — the simplest observable autonomous agent.
 *
 * A ReAct-shaped loop with three hard guardrails, a circuit breaker at 75 % of
 * the token budget, and a Verifier Agent gating the final answer. `FINAL:` is
 * the stop condition.
 *
 * The whole teaching point sits in the first four statements of the loop body:
 * the guards run **before** the model call, they run **every** iteration, and
 * nothing the model produces can move them. Everything after that is
 * bookkeeping.
 *
 * Two structural notes on the port. The TypeScript version is `async`; this
 * one is synchronous, because each iteration depends on the previous one and a
 * sync port keeps the guard arithmetic — the part worth reading — undiluted.
 * And `now` arrives through an injected {@see \AgenticAi\Ch14\ObservableAgent\Clock},
 * so the wall-clock guard is tested by advancing a fake rather than by waiting.
 */
final class Agent
{
    public const string STOP_TOKEN = 'FINAL:';

    public const string CONTINUE_PROMPT = 'Continue. End with FINAL: <answer>.';

    public const string REJECTED_PREFIX = 'verifier-rejected: ';

    public function __construct(
        private readonly Planner $planner,
        private readonly Verifier $verifier,
        private readonly Guardrails $guards,
        private readonly Tracer $tracer,
    ) {
    }

    public function run(string $goal): Result
    {
        $root = $this->openRootSpan($goal);
        $startedMs = $this->guards->nowMs();
        $tokens = 0;
        $model = $this->guards->primaryModel();
        $messages = [['role' => 'user', 'content' => $goal]];
        $cap = $this->guards->maxIterations();

        for ($iteration = 0; $iteration < $cap; $iteration++) {
            // Hard guards — deterministic, non-overridable, §14.9.1 (b).
            $tripped = $this->guards->tripped($tokens, $startedMs);
            if ($tripped !== null) {
                return $this->terminate($root, new RunProgress($iteration, $tokens), $tripped);
            }
            $model = $this->degrade($root, $model, $tokens);
            $reply = $this->planner->plan($model, $iteration, $messages);
            $tokens += $reply->totalTokens();
            $messages[] = ['role' => 'assistant', 'content' => $reply->content];

            if (str_contains($reply->content, self::STOP_TOKEN)) {
                return $this->conclude($root, $goal, $reply->content, new RunProgress($iteration + 1, $tokens));
            }
            // No FINAL yet -> loop. A real implementation dispatches tools here.
            $messages[] = ['role' => 'user', 'content' => self::CONTINUE_PROMPT];
        }

        return $this->terminate($root, new RunProgress($cap, $tokens), Guardrails::ITERATION_CAP);
    }

    /** Per §14.2.3 only the goal's *length* goes on the span, never the goal. */
    private function openRootSpan(string $goal): Span
    {
        return $this->tracer->start('agent.execute')->setAttribute('agent.goal_length', strlen($goal));
    }

    /**
     * §14.9.1 (c): at 75 % of the token budget, swap the primary model for the
     * cheaper one and record the swap as a span event so it is visible in the
     * trace rather than only in a bill.
     */
    private function degrade(Span $root, string $model, int $tokens): string
    {
        if (!$this->guards->mustDegrade($tokens, $model)) {
            return $model;
        }

        $small = $this->guards->smallModel();
        $root->addEvent('circuit-breaker.degrade', [
            'from' => $model,
            'to' => $small,
            'totalTokens' => $tokens,
        ]);

        return $small;
    }

    /** The model emitted a stop token: extract the candidate and gate it. */
    private function conclude(Span $root, string $goal, string $text, RunProgress $progress): Result
    {
        $candidate = trim(explode(self::STOP_TOKEN, $text, 2)[1] ?? '');
        $verdict = $this->verifier->verify($goal, $candidate);
        $root->setAttribute('agent.decision', 'final_answer');

        if (!$verdict->passed) {
            $root->fail('verifier-rejected')->end();

            return new Result(false, $progress, reason: self::REJECTED_PREFIX . $verdict->reason);
        }

        $root->succeed()->end();

        return new Result(true, $progress, output: $candidate);
    }

    /** Every guardrail trip exits here: error status on the span, typed Result out. */
    private function terminate(Span $root, RunProgress $progress, string $reason): Result
    {
        $root->fail($reason)->end();

        return new Result(false, $progress, reason: $reason);
    }
}
