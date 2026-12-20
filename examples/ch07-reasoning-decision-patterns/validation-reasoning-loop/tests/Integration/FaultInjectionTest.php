<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Integration;

use AgenticAi\Ch07\ValidationReasoningLoop\LlmProposer;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopFailure;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopResult;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopSuccess;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\FaultLlm;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\FaultSchedule;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\LoopHarness;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\ThrowingLlm;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/LoopHarness.php';
require_once __DIR__ . '/../Support/FaultLlm.php';
require_once __DIR__ . '/../Support/ThrowingLlm.php';

/**
 * Fault injection: one scheduled fault on the first model call, then `ok`.
 * Each test pins what the loop does today, not what it should do.
 *
 * The faults are injected at the HTTP layer, under the real `OpenRouterLlm`.
 * Every fault that gives the proposer no plan sends it to the
 * scripted fallback, whose first plan the schema gate refuses. The second
 * (`ok`) call then gives a valid plan, so the run succeeds on iteration 2.
 */
final class FaultInjectionTest extends TestCase
{
    private LoopHarness $harness;

    protected function setUp(): void
    {
        $this->harness = new LoopHarness();
    }

    protected function tearDown(): void
    {
        $this->harness->remove();
    }

    public function testAFailedProviderCallBecomesNullAndTheRunSucceedsOnTheSecondTry(): void
    {
        $this->assertRecoversOnTheSecondIteration('call_error');
    }

    public function testATimeoutBecomesNullAndTheRunSucceedsOnTheSecondTryWithoutAWait(): void
    {
        $this->assertRecoversOnTheSecondIteration('timeout');
    }

    public function testARateLimitBecomesNullAndIsNotRetriedInPlace(): void
    {
        $this->assertRecoversOnTheSecondIteration('rate_limit');
    }

    public function testAnLlmThatThrowsEndsTheRunWithThatException(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('injected: provider error');

        $this->harness->loop(new LlmProposer(new ThrowingLlm()))->run('test goal');
    }

    public function testAReplyCutOffMidwayFallsBackToTheScriptedPlanAndSucceedsOnTheSecondTry(): void
    {
        $this->assertRecoversOnTheSecondIteration('truncated');
    }

    public function testTextThatIsNotJsonFallsBackToTheScriptedPlanAndSucceedsOnTheSecondTry(): void
    {
        $this->assertRecoversOnTheSecondIteration('invalid_json');
    }

    public function testValidJsonOfTheWrongShapeIsRefusedByTheSchemaGateAndSucceedsOnTheSecondTry(): void
    {
        $this->assertRecoversOnTheSecondIteration('wrong_shape');
    }

    public function testAnEmptyReplyFallsBackToTheScriptedPlanAndSucceedsOnTheSecondTry(): void
    {
        $this->assertRecoversOnTheSecondIteration('empty');
    }

    public function testAPlanWrappedInProseAndACodeFenceIsNotParsedAndSucceedsOnTheSecondTry(): void
    {
        $this->assertRecoversOnTheSecondIteration('noisy');
    }

    public function testRepeatedBadRepliesUseUpTheIterationCeilingAndEndInAFailureResult(): void
    {
        $llm = new FaultLlm(array_fill(0, 5, 'invalid_json'));

        $result = $this->runLoop($llm);

        self::assertInstanceOf(LoopFailure::class, $result);
        self::assertSame('schema-invalid', $result->error);
        self::assertSame(5, $result->iterations());
        self::assertSame(5, $llm->callCount());
    }

    public function testASeedGivesTheSameScheduleEveryTime(): void
    {
        $first = FaultSchedule::seeded(7, 40, 0.3);

        self::assertSame($first, FaultSchedule::seeded(7, 40, 0.3));
        self::assertNotSame($first, FaultSchedule::seeded(8, 40, 0.3));
        self::assertSame(
            ['ok', 'noisy', 'invalid_json', 'ok', 'ok', 'truncated', 'ok', 'timeout', 'empty', 'noisy'],
            FaultSchedule::seeded(1, 10, 0.5),
        );
    }

    private function assertRecoversOnTheSecondIteration(string $fault): void
    {
        $llm = new FaultLlm([$fault]);

        $result = $this->runLoop($llm);

        self::assertInstanceOf(LoopSuccess::class, $result);
        self::assertSame(2, $result->iterations());
        self::assertSame(2, $llm->callCount());
    }

    private function runLoop(FaultLlm $llm): LoopResult
    {
        return $this->harness->loop(new LlmProposer($llm))->run('test goal');
    }
}
