<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch03\PatternsSampler;

use AgenticAi\Ch03\PatternsSampler\FixedClock;
use AgenticAi\Ch03\PatternsSampler\MockLlm;
use AgenticAi\Ch03\PatternsSampler\Patterns\DynamicRouting;
use AgenticAi\Ch03\PatternsSampler\Patterns\EvaluatorOptimizer;
use AgenticAi\Ch03\PatternsSampler\Patterns\FiveStepLoop;
use AgenticAi\Ch03\PatternsSampler\Patterns\HandoffSwarm;
use AgenticAi\Ch03\PatternsSampler\Patterns\PlanningDag;
use AgenticAi\Ch03\PatternsSampler\Patterns\Reflection;
use AgenticAi\Ch03\PatternsSampler\Patterns\SupervisorTeam;
use AgenticAi\Ch03\PatternsSampler\Patterns\ToolUse;
use PHPUnit\Framework\TestCase;

/**
 * One deterministic invariant block per pattern (mirrors the TS `patterns.test.ts`
 * invariants), driven entirely by MockLlm scripts — offline, no wall clock, no network.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 *   One test method per pattern demo (8) plus a handful of cross-cutting
 *   invariant checks -- each name reads as a sentence describing exactly one
 *   behaviour. Consolidating via a data provider would trade that clarity for
 *   a lower method count; the porting brief calls for the former.
 */
final class PatternsTest extends TestCase
{
    public function testFiveStepLoopTerminatesCleanWithinBudget(): void
    {
        $llm = new MockLlm(FiveStepLoop::script());
        $result = (new FiveStepLoop(silent: true))->run($llm);

        self::assertTrue($result['data']['clean']);
        self::assertLessThanOrEqual(10, $result['data']['iterations']);
        self::assertFalse(in_array(true, $result['data']['env']['dirty'], true));
    }

    public function testReflectionAcceptsAtThreshold(): void
    {
        $llm = new MockLlm(Reflection::script());
        $result = (new Reflection(silent: true))->run($llm);

        self::assertTrue($result['data']['hitThreshold']);
        $lastScore = end($result['data']['drafts'])['score'];
        self::assertGreaterThanOrEqual(Reflection::THRESHOLD, $lastScore);
    }

    public function testReflectionFallsBackToBestOfNWhenCapHit(): void
    {
        // All three passes stay below threshold -> cap hit -> best-of-N.
        $llm = new MockLlm([
            'draft one', '{"score":40,"notes":"too rough"}',
            'draft two', '{"score":65,"notes":"better but not there"}',
            'draft three', '{"score":50,"notes":"regressed"}',
        ]);
        $result = (new Reflection(silent: true))->run($llm);

        self::assertFalse($result['data']['hitThreshold']);
        self::assertSame('draft two', $result['data']['final']); // highest score (65) of the three
        self::assertCount(3, $result['data']['drafts']);
    }

    public function testToolUseFeedsTypedErrorBackThenSucceeds(): void
    {
        $llm = new MockLlm(ToolUse::script());
        $result = (new ToolUse(silent: true))->run($llm);

        self::assertTrue($result['data']['sawError']);
        self::assertSame(2, $result['data']['toolCalls']); // invalid attempt + valid retry
        self::assertSame('3.5 weeks is 2116800 seconds.', $result['data']['answer']);
    }

    public function testToolUseValidatorRejectsStringWeeks(): void
    {
        $result = ToolUse::callTool('convert_units', ['weeks' => '3.5']);

        self::assertTrue($result['isError']);
        self::assertStringContainsString('weeks', $result['message']);
    }

    public function testPlanningDagRespectsTopologicalOrderAndReplansOnce(): void
    {
        $llm = new MockLlm(PlanningDag::script());
        $result = (new PlanningDag(silent: true))->run($llm);

        self::assertSame(['A', 'B', 'C', 'D'], $result['data']['order']);
        self::assertSame(1, $result['data']['replans']);
        self::assertStringContainsStringIgnoringCase('museum', $result['data']['done']['D']);
    }

    public function testPlanningDagReadySetRespectsDependencies(): void
    {
        $steps = [
            ['id' => 'A', 'deps' => [], 'kind' => 'flights'],
            ['id' => 'B', 'deps' => ['A'], 'kind' => 'hotel'],
        ];
        $ready = PlanningDag::readySet($steps, []);

        self::assertCount(1, $ready);
        self::assertSame('A', $ready[0]['id']);
    }

    public function testSupervisorTeamCallsAllThreeRolesAndProducesThreeBullets(): void
    {
        $llm = new MockLlm(SupervisorTeam::script());
        $result = (new SupervisorTeam(silent: true))->run($llm);

        self::assertSame(['researcher', 'writer', 'editor'], $result['data']['rolesCalled']);
        self::assertCount(3, $result['data']['bullets']);
        self::assertTrue(SupervisorTeam::validateBullets($result['data']['bullets']));
    }

    public function testEvaluatorOptimizerAcceptsAtThreshold(): void
    {
        $llm = new MockLlm(EvaluatorOptimizer::script());
        $result = (new EvaluatorOptimizer(silent: true))->run($llm);

        self::assertTrue($result['data']['accepted']);
        self::assertFalse($result['data']['stoppedOnOscillation']);
        self::assertSame('Hydrate. Compile. Repeat.', $result['data']['final']);
    }

    public function testEvaluatorOptimizerStopsOnOscillationAndReturnsBestDraft(): void
    {
        // Three consecutive drops (80 -> 70 -> 50) trip the oscillation guard.
        $llm = new MockLlm([
            'tagline one', '{"score":80,"rubric":{"concise":true,"mentionsCoding":true,"humor":true},"notes":"n1"}',
            'tagline two', '{"score":70,"rubric":{"concise":true,"mentionsCoding":true,"humor":false},"notes":"n2"}',
            'tagline three', '{"score":50,"rubric":{"concise":false,"mentionsCoding":true,"humor":false},"notes":"n3"}',
        ]);
        $result = (new EvaluatorOptimizer(silent: true))->run($llm);

        self::assertFalse($result['data']['accepted']);
        self::assertTrue($result['data']['stoppedOnOscillation']);
        self::assertSame('tagline one', $result['data']['final']); // best of 80/70/50
    }

    public function testDynamicRoutingMapsAllThreeDifficultiesWithThreeRows(): void
    {
        $llm = new MockLlm(DynamicRouting::script());
        $result = (new DynamicRouting(clock: new FixedClock(0.0, 5.0), silent: true))->run($llm);

        $rows = $result['data']['rows'];
        self::assertCount(3, $rows);
        self::assertSame(
            ['trivial', 'standard', 'hard'],
            array_map(static fn (array $r): string => $r['difficulty'], $rows),
        );
        self::assertSame(3, count(array_unique(array_map(static fn (array $r): string => $r['model'], $rows))));
    }

    public function testHandoffSwarmChainsSalesTechBillingAndBlocksPingPong(): void
    {
        $llm = new MockLlm(HandoffSwarm::script());
        $result = (new HandoffSwarm(silent: true))->run($llm);

        self::assertSame(['sales', 'tech', 'billing', 'billing'], $result['data']['history']);
        self::assertSame(1, $result['data']['blockedAttempts']);
        self::assertSame('billing', $result['data']['finalAgent']);
    }

    public function testHandoffSwarmPingPongGuardIsPure(): void
    {
        self::assertTrue(HandoffSwarm::wouldPingPong(['sales', 'tech'], 'tech'));
        self::assertTrue(HandoffSwarm::wouldPingPong(['sales', 'tech'], 'sales'));
        self::assertFalse(HandoffSwarm::wouldPingPong(['sales', 'tech'], 'billing'));
        self::assertFalse(HandoffSwarm::wouldPingPong([], 'sales'));
    }
}
