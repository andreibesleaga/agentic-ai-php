<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner;

/** Paths to the checked-in fixtures, resolved once. */
final readonly class Fixtures
{
    public function analysis(): string
    {
        return dirname(__DIR__) . '/fixtures/analysis.json';
    }

    public function image(): string
    {
        return dirname(__DIR__) . '/fixtures/blister_pack.png';
    }
}
