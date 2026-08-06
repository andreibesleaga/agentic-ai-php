<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Support;

use AgenticAi\Ch16\HybridAgent\Planner;
use AgenticAi\Ch16\HybridAgent\PlanProposal;

/**
 * Replays a fixed list of proposals, repeating the last one forever.
 *
 * The orchestrator takes every collaborator through {@see HybridContext}, so the
 * suite builds these by hand — no mocking framework, and every assertion is
 * about recorded state rather than about a call having happened.
 */
final class FakePlanner implements Planner
{
    /** @var list<array{goal: string, prior: list<array<string, mixed>>}> */
    public array $calls = [];

    private int $index = 0;

    /** @param list<PlanProposal> $proposals */
    public function __construct(private readonly array $proposals)
    {
    }

    public function propose(string $goal, array $prior): PlanProposal
    {
        $this->calls[] = ['goal' => $goal, 'prior' => $prior];

        if ($this->proposals === []) {
            return new PlanProposal(0, []);
        }

        $proposal = $this->proposals[min($this->index, count($this->proposals) - 1)];
        ++$this->index;

        return $proposal;
    }

    public function isLive(): bool
    {
        return false;
    }
}
