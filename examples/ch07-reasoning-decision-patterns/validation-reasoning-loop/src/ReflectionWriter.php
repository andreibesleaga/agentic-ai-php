<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Turns a failure into a durable memory — the fifth primitive of §7.11, and the
 * point at which Chapter 7 composes with Chapter 6.
 *
 * Both failure modes get written: a step that threw (priority 1.0 — a concrete
 * tool failure is the most valuable thing to replay) and an exhausted iteration
 * ceiling (priority 0.8). The record shapes, ids, rewards and priorities are the
 * TypeScript original's verbatim.
 *
 * The buffer here is the **vendored** Chapter 6 `ExperienceBuffer`; see the
 * README on why it is a copy rather than a shared package.
 */
final readonly class ReflectionWriter
{
    private const float STEP_FAILURE_PRIORITY = 1.0;
    private const float EXHAUSTION_PRIORITY = 0.8;

    public function __construct(
        private ExperienceBuffer $buffer,
        private Clock $clock,
    ) {
    }

    /** A tool raised mid-plan. `$reason` is the thrown message. */
    public function recordStepFailure(string $goal, Plan $plan, Step $step, string $reason): void
    {
        $now = $this->clock->nowMs();

        $this->buffer->add(new Experience(
            id: "step-fail:{$step->id}:{$now}",
            state: ['goal' => $goal, 'plan' => $plan->toArray()],
            action: $step->tool,
            reward: -1.0,
            outcome: Outcome::Failure,
            priority: self::STEP_FAILURE_PRIORITY,
            ts: $now,
            reflection: "step {$step->id} failed: {$reason}",
        ));
    }

    /** The proposer never produced an admissible plan inside the ceiling. */
    public function recordExhaustion(string $goal, int $maxIterations, ?Rejection $prior): void
    {
        $now = $this->clock->nowMs();
        $lastReason = $prior?->reason->value ?? 'unknown';

        $this->buffer->add(new Experience(
            id: "loop-exhausted:{$now}",
            state: ['goal' => $goal],
            action: 'loop',
            reward: -1.0,
            outcome: Outcome::Failure,
            priority: self::EXHAUSTION_PRIORITY,
            ts: $now,
            reflection: "exhausted {$maxIterations} iterations; last rejection: {$lastReason}",
        ));
    }
}
