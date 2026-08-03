<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Support;

use AgenticAi\Ch06\ExperienceBuffer\Randomizer;

/**
 * Randomness as a script. Hands back the supplied draws in order, wrapping
 * around when they run out.
 *
 * This is why this port's sampling assertions can be exact — "slot 3, then slot
 * 7" — where the TypeScript original could only assert a ratio ("high should be
 * selected ~10x more often"). It is the whole reason {@see Randomizer} is an
 * interface rather than a seeded concrete class.
 */
final class SequenceRandomizer implements Randomizer
{
    private int $cursor = 0;

    /** @param list<float> $draws each in [0, 1) */
    public function __construct(private readonly array $draws)
    {
    }

    public function nextFloat(): float
    {
        $draw = $this->draws[$this->cursor % count($this->draws)];
        $this->cursor++;

        return $draw;
    }
}
