<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * An ordered list of steps — the reasoner's hypothesis, before any of it has
 * been allowed to touch a tool.
 */
final readonly class Plan
{
    /** @param list<Step> $steps */
    public function __construct(public array $steps)
    {
    }

    /** @return list<string> every distinct tool this plan intends to call */
    public function tools(): array
    {
        return array_values(array_unique(
            array_map(static fn (Step $step): string => $step->tool, $this->steps),
        ));
    }

    /** @return array<string,mixed> the shape written into a buffer reflection */
    public function toArray(): array
    {
        return ['steps' => array_map(static fn (Step $step): array => $step->toArray(), $this->steps)];
    }
}
