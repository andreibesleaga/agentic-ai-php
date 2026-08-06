<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Unit;

use AgenticAi\Ch16\HybridAgent\Plan;
use AgenticAi\Ch16\HybridAgent\Step;
use AgenticAi\Ch16\HybridAgent\StepKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of the TypeScript `tests/schemas.test.ts`, case for case.
 *
 * This is the boundary that keeps a malformed model response away from the
 * sandbox and the MCP server, so the interesting assertions are the rejections.
 */
final class SchemasTest extends TestCase
{
    #[Test]
    public function it_accepts_a_typed_tool_step(): void
    {
        $step = Step::safeParse([
            'kind' => 'tool',
            'tool' => 'query_orders',
            'args' => ['customerId' => 'abc', 'limit' => 5],
        ]);

        self::assertInstanceOf(Step::class, $step);
        self::assertSame(StepKind::Tool, $step->kind);
        self::assertSame('query_orders', $step->tool);
        self::assertSame(['customerId' => 'abc', 'limit' => 5], $step->args);
    }

    #[Test]
    public function it_accepts_an_exec_step(): void
    {
        $step = Step::safeParse(['kind' => 'exec', 'command' => 'echo hi']);

        self::assertInstanceOf(Step::class, $step);
        self::assertSame(StepKind::Exec, $step->kind);
        self::assertSame('echo hi', $step->command);
        self::assertNull($step->tool);
    }

    #[Test]
    public function it_rejects_an_unknown_kind(): void
    {
        self::assertNull(Step::safeParse(['kind' => 'magic']));
    }

    #[Test]
    public function it_rejects_a_step_whose_command_is_not_a_string(): void
    {
        self::assertNull(Step::safeParse(['kind' => 'exec', 'command' => ['echo', 'hi']]));
    }

    #[Test]
    public function a_plan_requires_at_least_one_step(): void
    {
        self::assertNull(Plan::safeParse(['steps' => []]));
    }

    #[Test]
    public function it_accepts_a_mixed_plan(): void
    {
        $plan = Plan::safeParse(['steps' => [
            ['kind' => 'tool', 'tool' => 'query_orders', 'args' => ['limit' => 1]],
            ['kind' => 'exec', 'command' => 'ls'],
        ]]);

        self::assertInstanceOf(Plan::class, $plan);
        self::assertCount(2, $plan->steps);
        self::assertSame(StepKind::Tool, $plan->steps[0]->kind);
        self::assertSame(StepKind::Exec, $plan->steps[1]->kind);
    }

    #[Test]
    public function it_rejects_non_array_steps(): void
    {
        self::assertNull(Plan::safeParse(['steps' => 'not-an-array']));
    }

    #[Test]
    public function it_rejects_entirely_malformed_input(): void
    {
        self::assertNull(Plan::safeParse(['_parseError' => 'garbage']));
        self::assertNull(Plan::safeParse('a bare string'));
        self::assertNull(Plan::safeParse(null));
    }

    #[Test]
    public function a_plan_is_rejected_when_any_one_of_its_steps_is(): void
    {
        $plan = Plan::safeParse(['steps' => [
            ['kind' => 'exec', 'command' => 'ls'],
            ['kind' => 'teleport'],
        ]]);

        self::assertNull($plan);
    }
}
