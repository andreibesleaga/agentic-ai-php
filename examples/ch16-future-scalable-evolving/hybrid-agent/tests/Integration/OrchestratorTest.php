<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Integration;

use AgenticAi\Ch16\HybridAgent\ExhaustionReason;
use AgenticAi\Ch16\HybridAgent\HybridContext;
use AgenticAi\Ch16\HybridAgent\HybridOrchestrator;
use AgenticAi\Ch16\HybridAgent\HybridResult;
use AgenticAi\Ch16\HybridAgent\PlanProposal;
use AgenticAi\Ch16\HybridAgent\ReflectionWriter;
use AgenticAi\Ch16\HybridAgent\RunLimits;
use AgenticAi\Tests\Ch16\HybridAgent\Support\FakeMcpClient;
use AgenticAi\Tests\Ch16\HybridAgent\Support\FakePlanner;
use AgenticAi\Tests\Ch16\HybridAgent\Support\FakeSandbox;
use AgenticAi\Tests\Ch16\HybridAgent\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';
require_once __DIR__ . '/../Support/FakePlanner.php';
require_once __DIR__ . '/../Support/FakeSandbox.php';
require_once __DIR__ . '/../Support/FakeMcpClient.php';

/**
 * Port of the TypeScript `tests/orchestrator.test.ts`, case for case, plus the
 * step-shape rejection the TypeScript suite leaves implicit.
 *
 * The reflection file is real (a temp path), because "did the §6.4 write
 * happen" is the acceptance criterion and asserting on a mock call would not
 * answer it.
 */
final class OrchestratorTest extends TestCase
{
    private string $reflectionsPath = '';

    protected function setUp(): void
    {
        $this->reflectionsPath = sys_get_temp_dir() . '/orch-' . bin2hex(random_bytes(6)) . '.jsonl';
    }

    protected function tearDown(): void
    {
        if (is_file($this->reflectionsPath)) {
            unlink($this->reflectionsPath);
        }
    }

    #[Test]
    public function it_dispatches_a_tool_step_through_mcp_and_returns_ok(): void
    {
        $planner = new FakePlanner([new PlanProposal(100, ['steps' => [
            ['kind' => 'tool', 'tool' => 'query_orders', 'args' => ['limit' => 5]],
        ]])]);
        $mcp = new FakeMcpClient(['rows' => [['id' => 'ord-1']]]);
        $sandbox = new FakeSandbox();

        $result = $this->orchestrate('get orders', new HybridContext($planner, $sandbox, $mcp, new RunLimits(1_000, 5)));

        self::assertTrue($result->isOk());
        self::assertSame(1, $result->iterations);
        self::assertSame(100, $result->totalTokens);
        self::assertCount(1, $mcp->calls);
        self::assertSame('query_orders', $mcp->calls[0]['name']);
        self::assertSame(5, $mcp->calls[0]['args']['limit']);
        self::assertSame([], $sandbox->calls);
        self::assertSame(['rows' => [['id' => 'ord-1']]], $result->trace[0]['result']);
    }

    #[Test]
    public function it_dispatches_an_exec_step_through_the_sandbox_and_returns_ok(): void
    {
        $planner = new FakePlanner([new PlanProposal(50, ['steps' => [
            ['kind' => 'exec', 'command' => 'echo hello'],
        ]])]);
        $sandbox = FakeSandbox::returning("hello\n");
        $mcp = new FakeMcpClient();

        $result = $this->orchestrate('run echo', new HybridContext($planner, $sandbox, $mcp));

        self::assertTrue($result->isOk());
        self::assertSame(['echo hello'], $sandbox->calls);
        self::assertSame([], $mcp->calls);
        self::assertSame("hello\n", $result->trace[0]['result']['stdout']);
    }

    #[Test]
    public function the_budget_is_checked_at_the_top_of_the_next_iteration(): void
    {
        // Iteration 1: the planner spends 2000 on a malformed plan → schema
        // reject, the loop continues. Iteration 2: the top-of-loop guard sees
        // spent=2000 >= budget=1500 and stops before another planner call.
        $planner = new FakePlanner([
            new PlanProposal(2_000, ['_parseError' => 'junk']),
            new PlanProposal(2_000, ['steps' => [['kind' => 'exec', 'command' => 'echo b']]]),
        ]);

        $result = $this->orchestrate('burn budget', new HybridContext(
            $planner,
            new FakeSandbox(),
            new FakeMcpClient(),
            new RunLimits(1_500, 5),
        ));

        self::assertFalse($result->isOk());
        self::assertSame(ExhaustionReason::BudgetExhausted, $result->reason);
        self::assertSame(2, $result->iterations);
        self::assertCount(1, $planner->calls, 'the second iteration must stop before proposing');

        $records = $this->reflections();
        self::assertCount(1, $records);
        self::assertSame('budget-exhausted', $records[0]['reason']);
        self::assertSame(FixedClock::NOW, $records[0]['at']);
    }

    #[Test]
    public function the_iteration_cap_ends_a_run_that_never_produces_a_valid_plan(): void
    {
        $planner = new FakePlanner([new PlanProposal(10, ['_parseError' => 'junk'])]);

        $result = $this->orchestrate('never-valid', new HybridContext(
            $planner,
            new FakeSandbox(),
            new FakeMcpClient(),
            new RunLimits(100_000, 3),
        ));

        self::assertFalse($result->isOk());
        self::assertSame(ExhaustionReason::IterationCap, $result->reason);
        self::assertSame(3, $result->iterations);
        self::assertSame(30, $result->totalTokens);
        self::assertSame(array_fill(0, 3, ['rejected' => 'schema']), $result->trace);

        $records = $this->reflections();
        self::assertSame('iteration-cap', $records[0]['reason']);
        self::assertSame('never-valid', $records[0]['goal']);
    }

    #[Test]
    public function a_malformed_plan_is_captured_in_the_trace_and_the_loop_continues(): void
    {
        $planner = new FakePlanner([
            new PlanProposal(5, ['steps' => 'not-an-array']),
            new PlanProposal(5, ['steps' => [['kind' => 'exec', 'command' => 'echo ok']]]),
        ]);

        $result = $this->orchestrate('recover', new HybridContext($planner, new FakeSandbox(), new FakeMcpClient()));

        self::assertTrue($result->isOk());
        self::assertSame(['rejected' => 'schema'], $result->trace[0]);
        self::assertSame(2, $result->iterations);
        self::assertFileDoesNotExist($this->reflectionsPath, 'a recovered run leaves no reflection');
    }

    #[Test]
    public function a_step_that_contradicts_its_own_kind_reaches_no_collaborator(): void
    {
        // Structurally valid — `kind` is a legal enum member — but semantically
        // empty: a tool step with no tool name. Neither collaborator may see it.
        $planner = new FakePlanner([new PlanProposal(1, ['steps' => [['kind' => 'tool']]])]);
        $sandbox = new FakeSandbox();
        $mcp = new FakeMcpClient();

        $result = $this->orchestrate('half a step', new HybridContext($planner, $sandbox, $mcp, new RunLimits(100_000, 1)));

        self::assertFalse($result->isOk());
        self::assertSame(ExhaustionReason::IterationCap, $result->reason);
        self::assertSame([], $sandbox->calls);
        self::assertSame([], $mcp->calls);
        self::assertSame('step-shape', $result->trace[0]['rejected']);
    }

    #[Test]
    public function the_prior_trace_is_handed_to_the_planner_on_the_next_turn(): void
    {
        $planner = new FakePlanner([
            new PlanProposal(1, ['_parseError' => 'junk']),
            new PlanProposal(1, ['steps' => [['kind' => 'exec', 'command' => 'echo ok']]]),
        ]);

        $this->orchestrate('with memory', new HybridContext($planner, new FakeSandbox(), new FakeMcpClient()));

        self::assertSame([], $planner->calls[0]['prior']);
        self::assertSame([['rejected' => 'schema']], $planner->calls[1]['prior']);
    }

    private function orchestrate(string $goal, HybridContext $context): HybridResult
    {
        $orchestrator = new HybridOrchestrator(new ReflectionWriter(new FixedClock(), $this->reflectionsPath));

        return $orchestrator->run($goal, $context);
    }

    /** @return list<array<string, mixed>> */
    private function reflections(): array
    {
        $records = [];
        foreach (explode("\n", trim((string) file_get_contents($this->reflectionsPath))) as $line) {
            /** @var array<string, mixed> $record */
            $record = json_decode($line, true, 512, \JSON_THROW_ON_ERROR);
            $records[] = $record;
        }

        return $records;
    }
}
