<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Unit;

use AgenticAi\Ch07\ValidationReasoningLoop\Plan;
use AgenticAi\Ch07\ValidationReasoningLoop\PlanScorer;
use AgenticAi\Ch07\ValidationReasoningLoop\Step;
use PHPUnit\Framework\TestCase;

/** Ported from the TypeScript original's "score() requires required-tool coverage". */
final class PlanScorerTest extends TestCase
{
    private function plan(): Plan
    {
        return new Plan([
            new Step('a', 'search', [], ['e']),
            new Step('b', 'draft', [], ['e']),
        ]);
    }

    public function testFullCoverageScoresOne(): void
    {
        self::assertSame(1.0, (new PlanScorer())->score($this->plan(), ['search']));
    }

    public function testHalfCoverageScoresAHalf(): void
    {
        self::assertSame(0.5, (new PlanScorer())->score($this->plan(), ['search', 'validate-evidence']));
    }

    public function testRequiringNothingScoresOne(): void
    {
        self::assertSame(1.0, (new PlanScorer())->score($this->plan(), []));
    }

    public function testNoCoverageScoresZero(): void
    {
        self::assertSame(0.0, (new PlanScorer())->score($this->plan(), ['validate-evidence']));
    }

    public function testRepeatingATooolDoesNotInflateTheScore(): void
    {
        $plan = new Plan([
            new Step('a', 'search', ['q' => 1], ['e']),
            new Step('b', 'search', ['q' => 2], ['e']),
        ]);

        self::assertSame(0.5, (new PlanScorer())->score($plan, ['search', 'validate-evidence']));
    }
}
