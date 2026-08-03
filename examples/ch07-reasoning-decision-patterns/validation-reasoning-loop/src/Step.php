<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * One step of a plan: a tool, its arguments, and the evidence the reasoner
 * claims to be acting on.
 *
 * Note that the constructor does NOT require a non-empty `$evidence`. The
 * minimum-one rule belongs to the *schema gate* ({@see PlanParser}), not to the
 * type, and keeping it there is deliberate: it is what makes the validator's
 * `missing-evidence` branch reachable from a hand-built plan in the tests while
 * being unreachable in normal operation, because the schema gate rejects such a
 * plan first. See the README's note on `schema-invalid` vs `missing-evidence`.
 */
final readonly class Step
{
    /**
     * @param array<string,mixed> $args
     * @param list<string>        $evidence
     */
    public function __construct(
        public string $id,
        public string $tool,
        public array $args,
        public array $evidence,
    ) {
    }

    /**
     * The redundant-call key, `tool:{"arg":1}`.
     *
     * The JSON is encoded exactly as JavaScript's `JSON.stringify` would render
     * it — no spaces, slashes unescaped, and an empty argument object as `{}`
     * rather than PHP's `[]` — so a PHP run and a TypeScript run compute the
     * same signature string for the same step.
     */
    public function signature(): string
    {
        $args = $this->args === [] ? new \stdClass() : $this->args;

        return $this->tool . ':' . json_encode($args, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> the shape written into a buffer reflection */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'tool' => $this->tool,
            'args' => $this->args === [] ? new \stdClass() : $this->args,
            'evidence' => $this->evidence,
        ];
    }
}
