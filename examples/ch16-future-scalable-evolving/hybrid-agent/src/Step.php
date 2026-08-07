<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * One step of a plan: either a typed MCP tool call or a sandboxed command.
 *
 * The TypeScript `StepSchema` is a loose Zod object — `tool`, `args` and
 * `command` are all optional whatever the `kind` says — and the orchestrator,
 * not the schema, decides whether a step is coherent (`kind === "exec" &&
 * step.command`). This port keeps that looseness deliberately: it is what makes
 * the `{rejected: "step-shape"}` trace entry reachable, and that entry is the
 * example's demonstration that a *structurally* valid model response can still
 * be *semantically* useless.
 */
final readonly class Step
{
    /** @param array<string, mixed>|null $args */
    public function __construct(
        public StepKind $kind,
        public ?string $tool = null,
        public ?array $args = null,
        public ?string $command = null,
    ) {
    }

    /**
     * The Zod `safeParse` boundary for a single step: a value or `null`, never
     * an exception. "The model produced garbage" is an expected outcome of the
     * loop, not an error condition.
     */
    public static function safeParse(mixed $candidate): ?self
    {
        if (!is_array($candidate)) {
            return null;
        }

        $kind = StepKind::tryFrom(is_string($candidate['kind'] ?? null) ? $candidate['kind'] : '');
        if ($kind === null) {
            return null;
        }

        $tool = $candidate['tool'] ?? null;
        $args = $candidate['args'] ?? null;
        $command = $candidate['command'] ?? null;

        if (!self::optionalString($tool) || !self::optionalString($command) || !self::optionalMap($args)) {
            return null;
        }

        /** @var array<string, mixed>|null $args */
        return new self($kind, $tool, $args, $command);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'tool' => $this->tool,
            'args' => $this->args,
            'command' => $this->command,
        ];
    }

    /** @phpstan-assert-if-true string|null $value */
    private static function optionalString(mixed $value): bool
    {
        return $value === null || is_string($value);
    }

    /** Zod's `z.record(z.unknown())`: a JSON object, so every key is a string. */
    private static function optionalMap(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (!is_array($value)) {
            return false;
        }

        $keys = array_keys($value);

        return $keys === array_values(array_filter($keys, is_string(...)));
    }
}
