<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Unit;

use AgenticAi\Ch01\EnterpriseRiskAuditor\Message;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Nodes;
use AgenticAi\Ch01\EnterpriseRiskAuditor\RiskGraph;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Role;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Status;
use AgenticAi\Ch01\EnterpriseRiskAuditor\UnknownThreadException;
use AgenticAi\Ch01\EnterpriseRiskAuditor\VendorRiskState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Pipeline routing and HITL resume — a translation of `tests/graph.test.ts`.
 *
 * The TypeScript suite mocks every node so that routing and resume are what is
 * under test, and asserts exact message counts to catch the quadratic-
 * duplication regression. Same here: the graph is built from delta-only stub
 * nodes, and the counts are asserted to the message.
 *
 * PHPMD's class-size and coupling limits are written for production classes.
 * A test class names every type it exercises and grows one public method per
 * behaviour, which is precisely the house style — so the relevant rules are
 * suppressed here rather than obeyed by merging assertions.
 *
 * @SuppressWarnings("PHPMD.ExcessiveClassLength")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final class RiskGraphTest extends TestCase
{
    /** @var list<string> */
    private array $calls = [];

    private VendorRiskState $initialState;

    protected function setUp(): void
    {
        $this->calls = [];
        $this->initialState = new VendorRiskState('https://acme.com', [
            'messages' => [new Message('Start audit', Role::Human)],
        ]);
    }

    /**
     * The graph under test, built from delta-only stub nodes — the equivalent
     * of the TypeScript suite's `vi.mock('../lib/agent/nodes')`. Each stub
     * records that it ran and returns ONLY its own message; the reducer
     * accumulates, which is what makes the exact counts below meaningful.
     */
    private function graph(): RiskGraph
    {
        $nodes = [];
        foreach (self::deltas() as $name => $delta) {
            $nodes[$name] = function () use ($name, $delta): array {
                $this->calls[] = $name;

                return $delta;
            };
        }

        return new RiskGraph($nodes);
    }

    /** @return array<string, array<string, mixed>> */
    private static function deltas(): array
    {
        return [
            Nodes::RESEARCH => [
                'securityData' => 'MFA supported. SOC2 certified.',
                'breachNews' => 'No breaches.',
                'vendorName' => 'acme.com',
                'status' => Status::RagCheck,
                'messages' => [new Message('Research done.')],
            ],
            Nodes::COMPLIANCE => [
                'complianceGaps' => [],
                'status' => Status::Analyzing,
                'messages' => [new Message('Compliance done.')],
            ],
            Nodes::ANALYZE => [
                'riskScore' => 25,
                'status' => Status::Complete,
                'messages' => [new Message('Analysis done.')],
            ],
            Nodes::APPROVAL_GATE => [
                'status' => Status::AwaitingApproval,
                'messages' => [new Message('Awaiting CISO approval.')],
            ],
        ];
    }

    // --- ported from tests/graph.test.ts ------------------------------------

    #[Test]
    public function it_builds_without_throwing(): void
    {
        self::assertInstanceOf(RiskGraph::class, $this->graph());
    }

    #[Test]
    public function the_first_invocation_interrupts_at_awaiting_approval(): void
    {
        self::assertSame(Status::AwaitingApproval, $this->graph()->invoke($this->initialState, 't1')->status);
    }

    #[Test]
    public function it_accumulates_exactly_one_message_per_node(): void
    {
        // 1 initial human + research + compliance + analyze + approval_gate = 5.
        self::assertCount(5, $this->graph()->invoke($this->initialState, 't2')->messages);
    }

    #[Test]
    public function resume_routes_to_complete_when_the_ciso_approves_and_no_node_re_runs(): void
    {
        $graph = $this->graph();

        $graph->invoke($this->initialState, 't3');
        self::assertSame([Nodes::RESEARCH, Nodes::COMPLIANCE, Nodes::ANALYZE, Nodes::APPROVAL_GATE], $this->calls);

        $graph->updateState('t3', true);
        $result = $graph->invoke(null, 't3');

        self::assertSame(Status::Complete, $result->status);
        // Research, compliance and analysis are NOT re-executed on resume.
        self::assertSame(1, count(array_keys($this->calls, Nodes::RESEARCH, true)));
        // 5 pre-approval messages + 1 finalize = 6, with no re-accumulation.
        self::assertCount(6, $result->messages);
    }

    #[Test]
    public function resume_routes_to_rejected_when_the_ciso_rejects(): void
    {
        $graph = $this->graph();
        $graph->invoke($this->initialState, 't4');
        $graph->updateState('t4', false);

        $result = $graph->invoke(null, 't4');

        self::assertSame(Status::Rejected, $result->status);
        self::assertCount(6, $result->messages);
    }

    // --- routing and checkpointing, directly --------------------------------

    /** @return iterable<string, array{bool|null, string}> */
    public static function decisions(): iterable
    {
        yield 'approved' => [true, RiskGraph::FINALIZE];
        yield 'rejected' => [false, RiskGraph::REJECT];
        yield 'undecided' => [null, RiskGraph::END];
    }

    #[Test]
    #[DataProvider('decisions')]
    public function route_maps_the_decision_to_a_target(?bool $approved, string $expected): void
    {
        $state = $this->initialState->withDelta(['approved' => $approved]);

        self::assertSame($expected, $this->graph()->route($state));
    }

    #[Test]
    public function resuming_without_a_decision_finalizes_nothing(): void
    {
        // Belt and braces: even if something resumed the thread with no decision
        // recorded, the audit must stay parked at the gate.
        $graph = $this->graph();
        $halted = $graph->invoke($this->initialState, 't5');

        $resumed = $graph->invoke(null, 't5');

        self::assertSame(Status::AwaitingApproval, $resumed->status);
        self::assertCount(count($halted->messages), $resumed->messages);
    }

    #[Test]
    public function resuming_an_unknown_thread_throws(): void
    {
        $this->expectException(UnknownThreadException::class);

        $this->graph()->invoke(null, 'never-started');
    }

    #[Test]
    public function updating_an_unknown_thread_throws(): void
    {
        $this->expectException(UnknownThreadException::class);

        $this->graph()->updateState('never-started', true);
    }

    #[Test]
    public function the_exception_names_the_thread_it_could_not_find(): void
    {
        $this->expectExceptionMessage('No checkpoint saved for thread "ghost".');

        $this->graph()->invoke(null, 'ghost');
    }

    #[Test]
    public function invoke_does_not_mutate_the_state_it_was_given(): void
    {
        $before = $this->initialState->toArray();

        $this->graph()->invoke($this->initialState, 't6');

        self::assertSame($before, $this->initialState->toArray());
    }

    #[Test]
    public function threads_are_independent_of_one_another(): void
    {
        $graph = $this->graph();
        $graph->invoke($this->initialState, 'a');
        $graph->invoke($this->initialState, 'b');

        $graph->updateState('a', true);

        self::assertSame(Status::Complete, $graph->invoke(null, 'a')->status);
        self::assertSame(Status::AwaitingApproval, $graph->invoke(null, 'b')->status);
    }

    #[Test]
    public function update_state_records_the_decision_without_advancing_the_audit(): void
    {
        $graph = $this->graph();
        $graph->invoke($this->initialState, 't7');

        $updated = $graph->updateState('t7', true);

        self::assertTrue($updated->approved);
        self::assertSame(Status::AwaitingApproval, $updated->status);
        self::assertCount(5, $updated->messages);
    }

    #[Test]
    public function the_terminals_say_what_the_typescript_says(): void
    {
        $graph = $this->graph();
        $graph->invoke($this->initialState, 't8');
        $graph->updateState('t8', true);
        $approved = $graph->invoke(null, 't8');

        $graph->invoke($this->initialState, 't9');
        $graph->updateState('t9', false);
        $rejected = $graph->invoke(null, 't9');

        $approvedMessages = $approved->messages;
        $rejectedMessages = $rejected->messages;

        self::assertSame('CISO approved. Final vendor risk report generated.', end($approvedMessages)->content);
        self::assertSame('CISO rejected. Vendor flagged for manual security review.', end($rejectedMessages)->content);
    }

    #[Test]
    public function the_interrupt_point_is_the_approval_gate(): void
    {
        self::assertSame(Nodes::APPROVAL_GATE, RiskGraph::INTERRUPT_AFTER);
    }
}
