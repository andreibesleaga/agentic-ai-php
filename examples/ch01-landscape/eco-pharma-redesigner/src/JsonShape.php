<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\InvalidAnalysisException;

/**
 * The primitive half of the hand-written validators that stand in for zod.
 *
 * Five methods, each doing one narrowing with a field-accurate error message.
 * PHPStan runs at level 9, so every `mixed` from `json_decode()` has to pass
 * through something like this before it reaches a typed DTO — here that is a
 * teaching point, not merely a lint rule.
 */
final readonly class JsonShape
{
    /**
     * @param  string               $where a human-readable path, for the error message
     * @return array<string, mixed>
     */
    public function object(mixed $raw, string $where): array
    {
        if (!is_array($raw)) {
            throw new InvalidAnalysisException("{$where} must be an object.");
        }

        $out = [];
        foreach ($raw as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /** @param array<string, mixed> $raw */
    public function text(array $raw, string $field, string $where): string
    {
        $value = $raw[$field] ?? null;
        if (!is_string($value)) {
            throw new InvalidAnalysisException("{$where}.{$field} must be a string.");
        }

        return $value;
    }

    /** @param array<string, mixed> $raw */
    public function number(array $raw, string $field, string $where): float
    {
        $value = $raw[$field] ?? null;
        if (!is_int($value) && !is_float($value)) {
            throw new InvalidAnalysisException("{$where}.{$field} must be a number.");
        }

        return (float) $value;
    }

    /**
     * @param  array<string, mixed> $raw
     * @return list<string>
     */
    public function textList(array $raw, string $field, string $where): array
    {
        $items = [];
        foreach ($this->rawList($raw, $field, $where) as $index => $item) {
            if (!is_string($item)) {
                throw new InvalidAnalysisException("{$where}.{$field}[{$index}] must be a string.");
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>       $raw
     * @return list<array<string, mixed>>
     */
    public function objectList(array $raw, string $field, string $where): array
    {
        $items = [];
        foreach ($this->rawList($raw, $field, $where) as $index => $item) {
            $items[] = $this->object($item, "{$where}.{$field}[{$index}]");
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>     $raw
     * @return array<int|string, mixed>
     */
    private function rawList(array $raw, string $field, string $where): array
    {
        $value = $raw[$field] ?? null;
        if (!is_array($value)) {
            throw new InvalidAnalysisException("{$where}.{$field} must be an array.");
        }

        return $value;
    }
}
