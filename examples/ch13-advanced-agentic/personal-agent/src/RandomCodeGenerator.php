<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Six uppercase hex characters from three cryptographically random bytes —
 * the TypeScript original's `randomBytes(3).toString("hex").toUpperCase()`.
 *
 * Short enough to read aloud, and `random_bytes()` rather than `rand()`
 * because a guessable code is an open door: redeeming one is what grants a
 * stranger the agent's attention.
 */
final readonly class RandomCodeGenerator implements CodeGenerator
{
    private const int CODE_BYTES = 3;

    public function next(): string
    {
        return strtoupper(bin2hex(random_bytes(self::CODE_BYTES)));
    }
}
