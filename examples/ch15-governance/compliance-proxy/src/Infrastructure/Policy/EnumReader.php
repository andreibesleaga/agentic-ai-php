<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidPolicyException;
use BackedEnum;

/**
 * `tryFrom` with a policy-shaped error message.
 *
 * `action: blcok` must not silently become "no enforcement" — a typo in a
 * governance file has to be loud, and naming the exact path is what makes it
 * fixable without reading the source.
 */
final class EnumReader
{
    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T
     */
    public static function read(string $enum, string $value, string $path): BackedEnum
    {
        return $enum::tryFrom($value)
            ?? throw new InvalidPolicyException("Invalid policy file: `{$path}` has unknown value \"{$value}\".");
    }
}
