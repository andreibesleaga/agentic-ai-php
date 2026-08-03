<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * An inclusive numeric range with an optional upper end. Depending on the
 * {@see RuleType} it bounds a number's value, a string's length, or a list's
 * item count — one concept, three uses, which is why it is its own type.
 */
final readonly class Bounds
{
    public function __construct(public float $min, public ?float $max = null)
    {
    }

    public function excludes(float $value): bool
    {
        return $value < $this->min || ($this->max !== null && $value > $this->max);
    }

    /** Human-readable tail of a validation message ("between 0 and 1"). */
    public function describe(): string
    {
        if ($this->max === null) {
            return 'at least ' . $this->format($this->min);
        }

        return 'between ' . $this->format($this->min) . ' and ' . $this->format($this->max);
    }

    /** Trim trailing zeros so 10.0 prints as "10" and 0.5 stays "0.5". */
    private function format(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
