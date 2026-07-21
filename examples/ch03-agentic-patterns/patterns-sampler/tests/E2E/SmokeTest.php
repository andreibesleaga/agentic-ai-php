<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch03\PatternsSampler\E2E;

use AgenticAi\Ch03\PatternsSampler\OpenRouterLlm;
use AgenticAi\Ch03\PatternsSampler\Patterns\DynamicRouting;
use AgenticAi\Ch03\PatternsSampler\Patterns\EvaluatorOptimizer;
use AgenticAi\Ch03\PatternsSampler\Patterns\FiveStepLoop;
use AgenticAi\Ch03\PatternsSampler\Patterns\HandoffSwarm;
use AgenticAi\Ch03\PatternsSampler\Patterns\PlanningDag;
use AgenticAi\Ch03\PatternsSampler\Patterns\Reflection;
use AgenticAi\Ch03\PatternsSampler\Patterns\SupervisorTeam;
use AgenticAi\Ch03\PatternsSampler\Patterns\ToolUse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Live smoke test: each of the 8 patterns runs once against real OpenRouter,
 * asserting only shape (non-empty summary, at least one LLM call) — never
 * content. Skipped cleanly unless both RUN_LIVE_TESTS=1 and
 * OPENROUTER_API_KEY are set; never run by the default (keyless, offline)
 * `ch03` suite, which excludes the `live` group (see phpunit.xml).
 */
#[Group('live')]
final class SmokeTest extends TestCase
{
    private function requireLive(): OpenRouterLlm
    {
        $runLive = getenv('RUN_LIVE_TESTS');
        $apiKey = getenv('OPENROUTER_API_KEY') ?: null;

        if ($runLive !== '1' || $apiKey === null || $apiKey === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and OPENROUTER_API_KEY to run this live smoke test.');
        }

        return new OpenRouterLlm($apiKey);
    }

    /** @param class-string $class */
    private function assertPatternRunsLive(string $class): void
    {
        $llm = $this->requireLive();
        $result = (new $class())->run($llm);

        self::assertNotSame('', trim($result['summary']));
        self::assertGreaterThan(0, $result['calls']);
    }

    public function testFiveStepLoopLive(): void
    {
        $this->assertPatternRunsLive(FiveStepLoop::class);
    }

    public function testReflectionLive(): void
    {
        $this->assertPatternRunsLive(Reflection::class);
    }

    public function testToolUseLive(): void
    {
        $this->assertPatternRunsLive(ToolUse::class);
    }

    public function testPlanningDagLive(): void
    {
        $this->assertPatternRunsLive(PlanningDag::class);
    }

    public function testSupervisorTeamLive(): void
    {
        $this->assertPatternRunsLive(SupervisorTeam::class);
    }

    public function testEvaluatorOptimizerLive(): void
    {
        $this->assertPatternRunsLive(EvaluatorOptimizer::class);
    }

    public function testDynamicRoutingLive(): void
    {
        $this->assertPatternRunsLive(DynamicRouting::class);
    }

    public function testHandoffSwarmLive(): void
    {
        $this->assertPatternRunsLive(HandoffSwarm::class);
    }
}
