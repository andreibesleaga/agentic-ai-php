<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\Proposer;
use AgenticAi\Ch07\ValidationReasoningLoop\Rejection;

/**
 * Hands back a fixed candidate every time, and remembers the rejections it was
 * told about — which is how the tests check that the loop feeds a refusal back
 * to the proposer rather than merely retrying.
 */
final class StubProposer implements Proposer
{
    /** @var list<Rejection|null> */
    public array $priors = [];

    /** @param mixed $candidate returned verbatim on every call */
    public function __construct(private readonly mixed $candidate)
    {
    }

    public function propose(string $goal, ?Rejection $prior): mixed
    {
        $this->priors[] = $prior;

        return $this->candidate;
    }
}
