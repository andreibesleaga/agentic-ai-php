<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The boundary between untyped data and the typed domain — the PHP stand-in for
 * the TypeScript original's `ExperienceSchema.parse(e)`.
 *
 * PHP has no Zod (and no widely-used equivalent worth a dependency for eight
 * fields), so the schema is written out by hand. That turns out to be the
 * honest version of the lesson rather than a downgrade: every rule the Zod
 * schema states declaratively is visible here as a condition, including the two
 * the chapter's test suite exercises — `priority >= 0` and
 * `outcome ∈ {success, failure}`.
 *
 * Both entry points into the buffer go through this class: a record a caller
 * hands to `add()`, and a record read back off disk. Nothing malformed reaches
 * the SumTree.
 */
final readonly class ExperienceValidator
{
    /**
     * @param mixed $data typically a decoded JSON object or a literal array
     *
     * @throws InvalidExperienceException on any field that does not match
     */
    public function validate(mixed $data): Experience
    {
        if (!is_array($data)) {
            throw new InvalidExperienceException('experience must be an object, got ' . get_debug_type($data));
        }

        return new Experience(
            id: $this->string($data, 'id'),
            state: $this->record($data, 'state'),
            action: $this->string($data, 'action'),
            reward: $this->number($data, 'reward'),
            outcome: $this->outcome($data),
            priority: $this->priority($data),
            ts: $this->integer($data, 'ts'),
            reflection: $this->optionalString($data, 'reflection'),
        );
    }

    /** @param array<array-key,mixed> $data */
    private function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw $this->wrongType($field, 'string', $value);
        }

        return $value;
    }

    /** @param array<array-key,mixed> $data */
    private function optionalString(array $data, string $field): ?string
    {
        $value = $data[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw $this->wrongType($field, 'string or null', $value);
        }

        return $value;
    }

    /**
     * TypeScript's `z.record(z.unknown())`: any object, no constraint on the
     * values. An empty JSON object decodes to `[]` in PHP, which is why an empty
     * array is accepted here and re-encoded as `{}` on the way out.
     *
     * @param  array<array-key,mixed> $data
     * @return array<string,mixed>
     */
    private function record(array $data, string $field): array
    {
        $value = $data[$field] ?? null;
        if (!is_array($value)) {
            throw $this->wrongType($field, 'object', $value);
        }

        $record = [];
        foreach ($value as $key => $item) {
            $record[(string) $key] = $item;
        }

        return $record;
    }

    /** @param array<array-key,mixed> $data */
    private function number(array $data, string $field): float
    {
        $value = $data[$field] ?? null;
        // JSON integers decode to int, so both are the schema's `z.number()`.
        if (!is_int($value) && !is_float($value)) {
            throw $this->wrongType($field, 'number', $value);
        }

        return (float) $value;
    }

    /** @param array<array-key,mixed> $data */
    private function integer(array $data, string $field): int
    {
        $value = $data[$field] ?? null;
        if (!is_int($value)) {
            throw $this->wrongType($field, 'integer', $value);
        }

        return $value;
    }

    /**
     * TypeScript: `z.number().min(0)`.
     *
     * @param array<array-key,mixed> $data
     */
    private function priority(array $data): float
    {
        $priority = $this->number($data, 'priority');
        if ($priority < 0.0) {
            throw new InvalidExperienceException("field 'priority' must be >= 0, got {$priority}");
        }

        return $priority;
    }

    /**
     * `match` rather than `Outcome::from()`: it names both legal values at the
     * point of failure and keeps the error message in this class's voice.
     *
     * @param array<array-key,mixed> $data
     */
    private function outcome(array $data): Outcome
    {
        $value = $data['outcome'] ?? null;

        return match ($value) {
            'success' => Outcome::Success,
            'failure' => Outcome::Failure,
            default => throw $this->wrongType('outcome', '"success" or "failure"', $value),
        };
    }

    private function wrongType(string $field, string $expected, mixed $actual): InvalidExperienceException
    {
        return new InvalidExperienceException(sprintf(
            "field '%s' must be %s, got %s",
            $field,
            $expected,
            get_debug_type($actual),
        ));
    }
}
