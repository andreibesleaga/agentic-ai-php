<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The five value kinds this example's miniature schema kernel understands.
 *
 * Deliberately short. A schema library ships dozens of these; the whole point
 * of §5.3 is that the *boundary* matters, not the size of the library guarding
 * it — five kinds cover both contracts in this chapter.
 */
enum RuleType
{
    /** A string, optionally length-bounded. */
    case Text;

    /** An int or float, optionally range-bounded (booleans are rejected). */
    case Number;

    /** A canonical 8-4-4-4-12 hex UUID string. */
    case Uuid;

    /** A string drawn from a fixed set. */
    case Enum;

    /** A list of strings, optionally bounded by item count. */
    case TextList;
}
