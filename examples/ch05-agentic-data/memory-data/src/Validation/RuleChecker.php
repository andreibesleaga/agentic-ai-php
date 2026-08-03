<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The whole schema kernel: given a {@see Rule} and an untyped value, return the
 * violation as a sentence, or `null` when the value is fine.
 *
 * Forty lines is the honest size of "the parts of a validation library this
 * chapter actually uses". Writing it out rather than importing it keeps the
 * cost of a boundary check visible on the page — which is §5.3's point.
 */
final class RuleChecker
{
    /** 8-4-4-4-12 hex, case-insensitive — the same shape valibot's `v.uuid()` accepts. */
    public const string UUID_PATTERN = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/';

    public function violation(Rule $rule, mixed $value): ?string
    {
        return match ($rule->type) {
            RuleType::Text => $this->checkText($rule->bounds, $value),
            RuleType::Number => $this->checkNumber($rule->bounds, $value),
            RuleType::Uuid => $this->checkUuid($value),
            RuleType::Enum => $this->checkEnum($rule->allowed, $value),
            RuleType::TextList => $this->checkTextList($rule->bounds, $value),
        };
    }

    private function checkText(?Bounds $bounds, mixed $value): ?string
    {
        if (!is_string($value)) {
            return 'expected a string';
        }
        if ($bounds?->excludes((float) mb_strlen($value)) === true) {
            return 'expected ' . $bounds->describe() . ' characters';
        }

        return null;
    }

    private function checkNumber(?Bounds $bounds, mixed $value): ?string
    {
        // `is_bool` first: PHP would happily treat `true` as 1, and a confidence
        // score of `true` is a model mistake worth surfacing, not coercing.
        if (is_bool($value) || !(is_int($value) || is_float($value))) {
            return 'expected a number';
        }
        if ($bounds?->excludes((float) $value) === true) {
            return 'expected a number ' . $bounds->describe();
        }

        return null;
    }

    private function checkUuid(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(self::UUID_PATTERN, $value) !== 1) {
            return 'expected a UUID string';
        }

        return null;
    }

    /** @param list<string> $allowed */
    private function checkEnum(array $allowed, mixed $value): ?string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            return 'expected one of ' . implode(', ', $allowed);
        }

        return null;
    }

    private function checkTextList(?Bounds $bounds, mixed $value): ?string
    {
        if (!is_array($value) || array_filter($value, is_string(...)) !== $value) {
            return 'expected a list of strings';
        }
        if ($bounds?->excludes((float) count($value)) === true) {
            return 'expected ' . $bounds->describe() . ' items';
        }

        return null;
    }
}
