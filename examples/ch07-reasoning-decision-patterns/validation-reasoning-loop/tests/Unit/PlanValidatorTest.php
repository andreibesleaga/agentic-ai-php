<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Unit;

use AgenticAi\Ch07\ValidationReasoningLoop\Plan;
use AgenticAi\Ch07\ValidationReasoningLoop\PlanValidator;
use AgenticAi\Ch07\ValidationReasoningLoop\RejectionReason;
use AgenticAi\Ch07\ValidationReasoningLoop\Step;
use PHPUnit\Framework\TestCase;

/**
 * Ported from the TypeScript original's
 * "validate() detects missing-evidence / redundant-call / mutual-exclusion".
 *
 * Note how the `missing-evidence` case is reached: by building a `Step` with an
 * empty evidence array **directly**, bypassing the schema gate — the TypeScript
 * test does the same thing with an `as Step` cast. In normal operation that
 * branch is unreachable, because `PlanParser` refuses such a plan first as
 * `schema-invalid`.
 */
final class PlanValidatorTest extends TestCase
{
    public function testItRejectsAStepThatCitesNoEvidence(): void
    {
        $plan = new Plan([new Step('a', 't', [], [])]);

        $rejection = (new PlanValidator())->validate($plan, []);

        self::assertNotNull($rejection);
        self::assertSame(RejectionReason::MissingEvidence, $rejection->reason);
        self::assertSame('a', $rejection->offendingStepId);
    }

    public function testItRejectsACallThatHasAlreadyBeenMade(): void
    {
        // The literal signature also pins the JSON separator choice.
        $recent = ['t:{"x":1}' => true];
        $plan = new Plan([new Step('b', 't', ['x' => 1], ['e'])]);

        $rejection = (new PlanValidator())->validate($plan, $recent);

        self::assertNotNull($rejection);
        self::assertSame(RejectionReason::RedundantToolCall, $rejection->reason);
        self::assertSame('b', $rejection->offendingStepId);
    }

    public function testItRejectsASecondExecuteStep(): void
    {
        $plan = new Plan([
            new Step('c1', 'execute', ['target' => 'a'], ['e']),
            new Step('c2', 'execute', ['target' => 'b'], ['e']),
        ]);

        $rejection = (new PlanValidator())->validate($plan, []);

        self::assertNotNull($rejection);
        self::assertSame(RejectionReason::MutualExclusionViolated, $rejection->reason);
        self::assertSame('c2', $rejection->offendingStepId);
    }

    public function testASingleExecuteStepIsAllowed(): void
    {
        $plan = new Plan([new Step('c1', 'execute', ['target' => 'a'], ['e'])]);

        self::assertNull((new PlanValidator())->validate($plan, []));
    }

    public function testACleanPlanPasses(): void
    {
        $plan = new Plan([
            new Step('s1', 'search', ['query' => 'topic'], ['seed-source']),
            new Step('s2', 'draft', ['topic' => 'topic'], ['doc-A']),
        ]);

        self::assertNull((new PlanValidator())->validate($plan, []));
    }

    public function testTheSignatureMatchesJavaScriptJsonStringify(): void
    {
        // No spaces, and an empty argument object renders as {} rather than [].
        self::assertSame('t:{"x":1}', (new Step('b', 't', ['x' => 1], ['e']))->signature());
        self::assertSame('t:{}', (new Step('b', 't', [], ['e']))->signature());
    }
}
