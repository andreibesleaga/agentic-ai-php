<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * Numbered, aligned step printer so an offline run reads as a story. Mirrors
 * TS `trace()` / `resetTrace()` (trace.ts).
 */
final class Trace
{
    private static int $counter = 0;

    /** Reset the step counter — call at the start of each run for clean numbering. */
    public static function reset(): void
    {
        self::$counter = 0;
    }

    /** Print an aligned, numbered trace step: `[3] critic  score=78`. */
    public static function step(string $step, mixed $detail = null): void
    {
        self::$counter++;
        $n = str_pad('[' . self::$counter . ']', 5);
        $label = str_pad($step, 22);
        $suffix = match (true) {
            $detail === null => '',
            is_string($detail) => $detail,
            default => (string) json_encode($detail),
        };
        echo rtrim($n . $label . $suffix) . PHP_EOL;
    }
}
