<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Integration;

use AgenticAi\Ch07\ValidationReasoningLoop\Experience;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopSuccess;
use AgenticAi\Ch07\ValidationReasoningLoop\ScriptedProposer;
use AgenticAi\Ch07\ValidationReasoningLoop\Step;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\LoopHarness;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\RecordingDispatcher;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\StubProposer;
use PHPUnit\Framework\TestCase;

// The repo-root autoloader maps test *classes* by file, not by PSR-4, so shared
// test helpers are required explicitly — same convention as ch04's `TempDir`.
require_once __DIR__ . '/../Support/LoopHarness.php';
require_once __DIR__ . '/../Support/RecordingDispatcher.php';
require_once __DIR__ . '/../Support/StubProposer.php';

/**
 * Port of the TypeScript original's `src/loop.test.ts`, case for case.
 *
 * Acceptance criteria from §7.11.1 Table 7-4:
 *   (a) Every plan passes through the validator before any tool fires.
 *   (b) Failed validation forces a re-proposal, up to a deterministic cap.
 *   (c) Each step records the evidence citations consulted.
 *   (d) Rejections and reflections persist into the (vendored) Ch 6 buffer.
 *
 * Integration rather than Unit because a run writes reflections to a real file
 * through the vendored buffer. Every clock is fixed and every randomiser seeded.
 */
final class ReasoningLoopTest extends TestCase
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

    public function testATheValidatorGatesEveryStepBeforeAnyToolFires(): void
    {
        $dispatcher = new RecordingDispatcher();
        // The scripted proposer returns invalid -> low-score -> valid.
        $result = $this->harness->loop(new ScriptedProposer(), $dispatcher)->run('test goal');

        self::assertInstanceOf(LoopSuccess::class, $result);
        // The first two plans must be refused before anything runs, so only the
        // third plan's tools may appear in the dispatch trace.
        self::assertSame(
            array_map(static fn (Step $step): string => $step->tool, $result->plan->steps),
            $dispatcher->dispatched,
        );
    }

    public function testBFailedValidationReProposesBoundedByMaxIterations(): void
    {
        $result = $this->harness->loop(new ScriptedProposer(), maxIterations: 5)->run('test goal');

        self::assertTrue($result->isOk());
        // Scripted proposer converges in 3: invalid -> low-score -> valid.
        self::assertSame(3, $result->iterations());
    }

    public function testBTheLoopGivesUpBeforeReachingAValidPlanWhenTheCapIsTooLow(): void
    {
        $harness = new LoopHarness('b.json');

        try {
            $result = $harness->loop(new ScriptedProposer(), maxIterations: 2)->run('test goal');

            self::assertFalse($result->isOk());
            self::assertSame(2, $result->iterations());
        } finally {
            $harness->remove();
        }
    }

    public function testCEveryExecutedStepRecordsEvidenceCitations(): void
    {
        $result = $this->harness->loop(new ScriptedProposer())->run('test goal');

        self::assertInstanceOf(LoopSuccess::class, $result);
        foreach ($result->plan->steps as $step) {
            self::assertGreaterThanOrEqual(1, count($step->evidence));
        }
    }

    public function testDAStepFailureProducesAReflectionInTheChapter6Buffer(): void
    {
        // Force a step-level failure with the "boom" tool.
        $proposer = new StubProposer(['steps' => [
            ['id' => 's1', 'tool' => 'search', 'args' => ['q' => 'x'], 'evidence' => ['doc-A']],
            ['id' => 's2', 'tool' => 'validate-evidence', 'args' => [], 'evidence' => ['doc-A']],
            ['id' => 's3', 'tool' => 'boom', 'args' => [], 'evidence' => ['doc-A']],
        ]]);

        $result = $this->harness->loop($proposer)->run('test goal');

        self::assertFalse($result->isOk());

        $reflections = $this->harness->buffer->list();
        self::assertGreaterThanOrEqual(1, count($reflections));

        $stepFailure = $this->find($reflections, 'boom');
        self::assertNotNull($stepFailure);
        self::assertStringContainsString('intentional failure', (string) $stepFailure->reflection);
        self::assertSame(1.0, $stepFailure->priority);
    }

    public function testDAnIterationCeilingFailureAlsoProducesAReflection(): void
    {
        $harness = new LoopHarness('c.json');
        // Never schema-valid: the step cites no evidence.
        $proposer = new StubProposer(['steps' => [
            ['id' => 'x', 'tool' => 'draft', 'args' => [], 'evidence' => []],
        ]]);

        try {
            $harness->loop($proposer, maxIterations: 2)->run('test goal');

            $exhausted = $this->find($harness->buffer->list(), 'loop');
            self::assertNotNull($exhausted);
            self::assertStringContainsString('exhausted', (string) $exhausted->reflection);
            self::assertStringContainsString('schema-invalid', (string) $exhausted->reflection);
        } finally {
            $harness->remove();
        }
    }

    public function testARefusalIsFedBackToTheProposerRatherThanRetriedBlindly(): void
    {
        $proposer = new StubProposer(['steps' => [
            ['id' => 'x', 'tool' => 'draft', 'args' => [], 'evidence' => []],
        ]]);

        $this->harness->loop($proposer, maxIterations: 3)->run('test goal');

        self::assertCount(3, $proposer->priors);
        self::assertNull($proposer->priors[0], 'the first attempt has no prior');
        self::assertNotNull($proposer->priors[1]);
        self::assertSame('schema-invalid', $proposer->priors[1]->reason->value);
    }

    /** @param list<Experience> $reflections */
    private function find(array $reflections, string $action): ?Experience
    {
        foreach ($reflections as $experience) {
            if ($experience->action === $action) {
                return $experience;
            }
        }

        return null;
    }
}
