<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

use function preg_replace_callback;

/**
 * KaibanJS' result-passing syntax, kept verbatim.
 *
 * A task description may quote an earlier task's output as `{taskResult:task1}`.
 * The TypeScript original wires the whole ETL chain with it, so the port keeps
 * the exact placeholder shape — it is what the chapter's listing shows.
 *
 * NeuronAI passes data between nodes through typed events instead, which is the
 * better engineering answer; this stays because it is the thing Chapter 8
 * teaches, and because the prompts in the book contain it literally.
 */
final readonly class TaskResultInterpolator
{
    private const string PATTERN = '/\{taskResult:([A-Za-z0-9_]+)\}/';

    /**
     * @param array<string, string> $results finished task results, keyed by task id
     */
    public function interpolate(string $description, array $results): string
    {
        // An id with no result yet is left untouched rather than blanked, so a
        // broken wiring shows up in the prompt instead of silently vanishing.
        return (string) preg_replace_callback(
            self::PATTERN,
            static function (array $match) use ($results): string {
                $id = (string) $match[1];

                return $results[$id] ?? (string) $match[0];
            },
            $description
        );
    }
}
