<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The deterministic proposer: three plans, handed out in order and then wrapped
 * around. It is what makes the whole example runnable and testable with no key,
 * no network and no cost.
 *
 * The three plans are chosen so that one run demonstrates every gate:
 *   1. **schema-invalid** — the second step cites no evidence, and the schema
 *      requires at least one, so {@see PlanParser} refuses it before the
 *      constraint validator ever sees it;
 *   2. **meta-cognitive-score-too-low** — legal, but it skips the required
 *      `validate-evidence` tool, so gate 3 scores it 0.5 against a 0.66 bar;
 *   3. **admitted** — covers the required tools, no duplicate calls, every step
 *      cited.
 *
 * So the loop converges in exactly three iterations, every time.
 *
 * NOTE on plan 1: it is rejected as `schema-invalid`, **not** as
 * `missing-evidence`. The TypeScript source once carried a comment claiming
 * otherwise; that comment was wrong and has since been corrected upstream. A
 * schema-valid plan can never have an empty evidence array, so the validator's
 * `missing-evidence` branch is reachable only from a hand-built plan — which is
 * exactly how the test suite reaches it.
 */
final class ScriptedProposer implements Proposer
{
    /** @var list<array<string,mixed>> */
    public const array SCRIPTED_PLANS = [
        // 1. Invalid — one step has no evidence; the schema gate rejects the plan.
        [
            'steps' => [
                ['id' => 's1', 'tool' => 'search', 'args' => ['query' => 'topic'], 'evidence' => ['seed-source']],
                ['id' => 's2', 'tool' => 'draft', 'args' => ['topic' => 'topic'], 'evidence' => []],
            ],
        ],
        // 2. Low-score — skips the required `validate-evidence` tool; the scorer rejects.
        [
            'steps' => [
                ['id' => 's1', 'tool' => 'search', 'args' => ['query' => 'topic'], 'evidence' => ['seed-source']],
                ['id' => 's2', 'tool' => 'draft', 'args' => ['topic' => 'topic'], 'evidence' => ['doc-A']],
            ],
        ],
        // 3. Valid — covers required tools, distinct calls, all evidence cited.
        [
            'steps' => [
                ['id' => 's1', 'tool' => 'search', 'args' => ['query' => 'topic'], 'evidence' => ['seed-source']],
                [
                    'id' => 's2',
                    'tool' => 'validate-evidence',
                    'args' => ['ids' => ['doc-A']],
                    'evidence' => ['doc-A'],
                ],
                ['id' => 's3', 'tool' => 'draft', 'args' => ['topic' => 'topic'], 'evidence' => ['doc-A']],
            ],
        ],
    ];

    private int $cursor = 0;

    /** The TypeScript closure's `let i = 0` — one cursor per proposer instance. */
    public function propose(string $goal, ?Rejection $prior): mixed
    {
        $plan = self::SCRIPTED_PLANS[$this->cursor % count(self::SCRIPTED_PLANS)];
        $this->cursor++;

        return $plan;
    }
}
