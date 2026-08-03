<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * One episodic memory: what the agent saw, what it did, how that went, and —
 * the point of the whole chapter — what it wants to remember about it.
 *
 * The TypeScript original declares this as a Zod schema and infers the type
 * from it. PHP has no Zod, so the two halves are separate and explicit: this
 * class is the *typed* record (PHP's own type system enforces it once you hold
 * an instance), and {@see ExperienceValidator} is the *boundary* that turns an
 * untrusted array — from a caller, or from the JSON file — into one.
 *
 * @see ExperienceValidator for the field-by-field rules
 */
final readonly class Experience
{
    /**
     * @param array<string,mixed> $state arbitrary observation payload (TS `z.record(z.unknown())`)
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") — this is the DTO the
     * parameter limit exists to encourage, not a behavioural method that should
     * have been given one. The eight fields are exactly the eight the §6.7
     * schema prints in the book; grouping them into sub-objects would change
     * the record a reader is following and buy nothing.
     */
    public function __construct(
        public string $id,
        public array $state,
        public string $action,
        public float $reward,
        public Outcome $outcome,
        public float $priority,
        public int $ts,
        public ?string $reflection = null,
    ) {
    }

    /** Immutable update — the only field replay ever rewrites. */
    public function withPriority(float $priority): self
    {
        return new self(
            $this->id,
            $this->state,
            $this->action,
            $this->reward,
            $this->outcome,
            $priority,
            $this->ts,
            $this->reflection,
        );
    }

    /**
     * The on-disk shape, in the TypeScript original's field order.
     *
     * `reflection` is omitted entirely when null, because `JSON.stringify` drops
     * an `undefined` property — that is what keeps a `buffer.json` written here
     * byte-comparable with one written by the TypeScript or Python version.
     *
     * An empty `state` becomes `stdClass` so it encodes as `{}` rather than
     * PHP's `[]`; the TypeScript record type is an object, and the test fixtures
     * use `state: {}`.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $record = [
            'id' => $this->id,
            'state' => $this->state === [] ? new \stdClass() : $this->state,
            'action' => $this->action,
            'reward' => $this->reward,
            'outcome' => $this->outcome->value,
        ];
        if ($this->reflection !== null) {
            $record['reflection'] = $this->reflection;
        }
        $record['priority'] = $this->priority;
        $record['ts'] = $this->ts;

        return $record;
    }
}
