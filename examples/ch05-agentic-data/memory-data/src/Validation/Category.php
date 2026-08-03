<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/** The primary domain category of a research brief (§5.3). */
enum Category: string
{
    case Technology = 'technology';
    case Science = 'science';
    case Business = 'business';
    case Other = 'other';

    /**
     * The legal wire values — for the schema's `enum` keyword and the rule
     * table. Derived from `cases()`, so the two cannot drift.
     *
     * @return list<string>
     */
    public static function wireValues(): array
    {
        return array_column(self::cases(), 'value');
    }
}
