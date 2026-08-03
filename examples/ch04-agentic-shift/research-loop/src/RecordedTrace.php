<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

/**
 * Keeps the trace in memory instead of printing it. Tests assert on the tags
 * the loop emitted (`RESUME`, `CACHED`, `CEILING`, …), which is a statement
 * about behaviour rather than about a mock's call count.
 */
final class RecordedTrace implements Trace
{
    /** @var list<array{tag: string, body: string}> */
    private array $lines = [];

    public function log(string $tag, string $body): void
    {
        $this->lines[] = ['tag' => $tag, 'body' => $body];
    }

    /** @return list<array{tag: string, body: string}> */
    public function lines(): array
    {
        return $this->lines;
    }

    /** @return list<string> */
    public function tags(): array
    {
        return array_map(static fn (array $line): string => $line['tag'], $this->lines);
    }

    public function hasTag(string $tag): bool
    {
        return in_array($tag, $this->tags(), true);
    }
}
