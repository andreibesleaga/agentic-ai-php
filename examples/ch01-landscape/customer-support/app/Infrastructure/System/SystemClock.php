<?php

declare(strict_types=1);

namespace App\Infrastructure\System;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The one place in the application that reads the wall clock (PSR-20).
 *
 * Nothing else may call `now()`, `time()` or `new DateTimeImmutable()`: the
 * tests bind a fixed clock instead, so an asserted timestamp is a value the
 * test chose rather than a value the machine happened to have.
 */
final class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
