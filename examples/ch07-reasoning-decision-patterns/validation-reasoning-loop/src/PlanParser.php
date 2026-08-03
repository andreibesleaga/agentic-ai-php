<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Gate 1 — the schema gate. The PHP stand-in for the TypeScript original's
 * `PlanSchema.safeParse(candidate)`.
 *
 * A proposer returns whatever it likes: a decoded JSON blob from a model, or a
 * scripted array. Nothing downstream is allowed to see anything but a typed
 * {@see Plan}, and this is the only door.
 *
 * Two minimums are enforced here rather than in the value objects, exactly as
 * Zod does: a plan needs at least one step, and **every step needs at least one
 * evidence citation** (`z.array(z.string()).min(1)`). The second one matters
 * more than it looks — it is why the first scripted plan is rejected as
 * `schema-invalid` and never reaches the constraint validator's
 * `missing-evidence` branch. See the README.
 */
final readonly class PlanParser
{
    /**
     * @param mixed $candidate whatever the proposer returned
     *
     * @throws InvalidPlanException when the candidate is not a well-formed plan
     */
    public function parse(mixed $candidate): Plan
    {
        if (!is_array($candidate)) {
            throw new InvalidPlanException('plan must be an object, got ' . get_debug_type($candidate));
        }

        $steps = $candidate['steps'] ?? null;
        if (!is_array($steps) || $steps === []) {
            throw new InvalidPlanException('plan.steps must be a non-empty array');
        }

        return new Plan(array_values(array_map($this->parseStep(...), array_values($steps))));
    }

    /**
     * The non-throwing twin, and the one the loop actually uses.
     *
     * Zod exposes exactly this pair — `parse()` throws, `safeParse()` reports —
     * and the distinction matters here: a model proposing nonsense is an
     * expected event that becomes a `schema-invalid` rejection, not an error
     * anyone should be catching in the middle of a control flow.
     */
    public function tryParse(mixed $candidate): ?Plan
    {
        try {
            return $this->parse($candidate);
        } catch (InvalidPlanException) {
            return null;
        }
    }

    private function parseStep(mixed $step): Step
    {
        if (!is_array($step)) {
            throw new InvalidPlanException('step must be an object, got ' . get_debug_type($step));
        }

        return new Step(
            id: $this->string($step, 'id'),
            tool: $this->string($step, 'tool'),
            args: $this->args($step),
            evidence: $this->evidence($step),
        );
    }

    /** @param array<array-key,mixed> $step */
    private function string(array $step, string $field): string
    {
        $value = $step[$field] ?? null;
        if (!is_string($value)) {
            throw new InvalidPlanException("step.{$field} must be a string, got " . get_debug_type($value));
        }

        return $value;
    }

    /**
     * @param  array<array-key,mixed> $step
     * @return array<string,mixed>
     */
    private function args(array $step): array
    {
        $value = $step['args'] ?? null;
        if (!is_array($value)) {
            throw new InvalidPlanException('step.args must be an object, got ' . get_debug_type($value));
        }

        $args = [];
        foreach ($value as $key => $item) {
            $args[(string) $key] = $item;
        }

        return $args;
    }

    /**
     * TypeScript: `z.array(z.string()).min(1, "every step must cite evidence")`.
     *
     * @param  array<array-key,mixed> $step
     * @return list<string>
     */
    private function evidence(array $step): array
    {
        $value = $step['evidence'] ?? null;
        if (!is_array($value) || $value === []) {
            throw new InvalidPlanException('every step must cite evidence (step.evidence needs >= 1 entry)');
        }

        $evidence = [];
        foreach ($value as $citation) {
            if (!is_string($citation)) {
                throw new InvalidPlanException('step.evidence entries must be strings');
            }
            $evidence[] = $citation;
        }

        return $evidence;
    }
}
