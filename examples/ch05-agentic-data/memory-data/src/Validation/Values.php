<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * Reads typed values out of a payload that has *already* passed validation.
 *
 * PHP has no way to tell the type checker "this array was validated", so the
 * narrowing has to be redone when the DTO is built. Rather than defaulting
 * silently, each accessor raises `\LogicException` on a mismatch: reaching
 * that line means the rule table and the hydrator have drifted apart, which is
 * a programming error, not a data error.
 */
final class Values
{
    /** @param array<mixed, mixed> $values */
    public function text(array $values, string $field): string
    {
        $value = $values[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException("{$field} passed validation but is not a string");
        }

        return $value;
    }

    /** @param array<mixed, mixed> $values */
    public function number(array $values, string $field): float
    {
        $value = $values[$field] ?? null;
        if (!is_int($value) && !is_float($value)) {
            throw new \LogicException("{$field} passed validation but is not a number");
        }

        return (float) $value;
    }

    /**
     * @param array<mixed, mixed> $values
     *
     * @return list<string>
     */
    public function textList(array $values, string $field): array
    {
        $value = $values[$field] ?? null;
        if (!is_array($value)) {
            throw new \LogicException("{$field} passed validation but is not an array");
        }

        $items = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new \LogicException("{$field} passed validation but contains a non-string");
            }
            $items[] = $item;
        }

        return $items;
    }
}
