<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch10\ArchetypeArena;

use AgenticAi\Ch10\ArchetypeArena\Archetypes\Blackboard;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Consensus;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Hierarchical;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\RoundRobin;
use AgenticAi\Ch10\ArchetypeArena\FixedClock;
use AgenticAi\Ch10\ArchetypeArena\MetricsCollector;
use AgenticAi\Ch10\ArchetypeArena\MockLlm;
use AgenticAi\Ch10\ArchetypeArena\Resolution;
use AgenticAi\Ch10\ArchetypeArena\Ticket;
use AgenticAi\Ch10\ArchetypeArena\Tickets;
use PHPUnit\Framework\TestCase;

/**
 * One deterministic invariant block per archetype (mirrors TS
 * `archetypes.test.ts` per the port spec): vote counting incl. 3-way-tie ->
 * moderator; rotation T1..T4 -> W1,W2,W3,W1; blackboard terminates on empty
 * board AND on maxRounds with unclaimed reported; hierarchical routes each
 * ticket to the right specialist.
 */
final class ArchetypesTest extends TestCase
{
    /**
     * The archetypes print their trace as they run (that is the demo). Swallow
     * it here so it does not land in the PHPUnit progress output.
     */
    protected function setUp(): void
    {
        ob_start();
    }

    protected function tearDown(): void
    {
        ob_end_clean();
    }

    // --- Consensus: vote tally --------------------------------------------------

    public function testTallyVotePicksStrictPlurality(): void
    {
        $tally = Consensus::tallyVote(['account', 'account', 'billing']);

        self::assertSame('account', $tally['winner']);
        self::assertSame(['account' => 2, 'billing' => 1], $tally['counts']);
    }

    public function testTallyVoteThreeWaySplitHasNoWinner(): void
    {
        $tally = Consensus::tallyVote(['account', 'billing', 'technical']);

        self::assertNull($tally['winner']);
    }

    public function testConsensusDefaultScriptResolvesAllFourTicketsWithoutModerator(): void
    {
        $llm = new MockLlm(Consensus::script());
        $metrics = new MetricsCollector('consensus', new FixedClock([0.0, 1.0]));

        $result = Consensus::run($llm, Tickets::all(), $metrics);

        self::assertCount(4, $result->resolutions);
        self::assertSame(0, $result->metrics->coordCalls, 'no 3-way ties in the default script -> no moderator calls');
        // T4 is the contested ticket: 2-1 retention over billing.
        $byId = self::indexById($result->resolutions);
        self::assertSame('retention', $byId['T4']->category);
    }

    public function testConsensusThreeWaySplitCallsModerator(): void
    {
        $ticket = new Ticket('TX', 'an ambiguous ticket');
        $script = [
            (string) json_encode(['ticketId' => 'TX', 'category' => 'account', 'priority' => 2, 'draftReply' => 'a']),
            (string) json_encode(['ticketId' => 'TX', 'category' => 'billing', 'priority' => 2, 'draftReply' => 'b']),
            (string) json_encode(['ticketId' => 'TX', 'category' => 'technical', 'priority' => 2, 'draftReply' => 'c']),
            (string) json_encode(['category' => 'billing']), // moderator breaks the tie
        ];
        $llm = new MockLlm($script);
        $metrics = new MetricsCollector('consensus', new FixedClock([0.0, 1.0]));

        $result = Consensus::run($llm, [$ticket], $metrics);

        self::assertSame('billing', $result->resolutions[0]->category);
        self::assertSame(1, $result->metrics->coordCalls, 'exactly one moderator call breaks the 3-way tie');
    }

    // --- Round-robin: deterministic rotation ------------------------------------

    public function testRoundRobinRotatesT1ThroughT4AcrossThreeWorkers(): void
    {
        $assignments = RoundRobin::dispatch(Tickets::all(), 3);
        $workers = array_map(static fn (array $a): int => $a['worker'], $assignments);

        // Worker indices 0,1,2 correspond to W1,W2,W3 -> T1..T4 => W1,W2,W3,W1.
        self::assertSame([0, 1, 2, 0], $workers);
    }

    public function testRoundRobinRunAssignsWorkersInHandledByField(): void
    {
        $llm = new MockLlm(RoundRobin::script());
        $metrics = new MetricsCollector('round-robin', new FixedClock([0.0, 1.0]));

        $result = RoundRobin::run($llm, Tickets::all(), $metrics);

        self::assertSame(
            ['worker-1', 'worker-2', 'worker-3', 'worker-1'],
            array_map(static fn (Resolution $r): string => $r->handledBy, $result->resolutions),
        );
        self::assertSame(0, $result->metrics->coordCalls, 'dispatch has no LLM in it — zero coordination calls');
    }

    // --- Blackboard: termination rules -------------------------------------------

    public function testBlackboardResolvesAllAndTerminatesOnEmptyBoard(): void
    {
        $llm = new MockLlm(Blackboard::script());
        $metrics = new MetricsCollector('blackboard', new FixedClock([0.0, 1.0]));

        $result = Blackboard::run($llm, Tickets::all(), $metrics);

        self::assertCount(4, $result->resolutions);
        self::assertSame([], $result->unclaimed);
    }

    public function testBlackboardHardStopsAtMaxRoundsAndReportsUnclaimed(): void
    {
        $ids = array_map(static fn (Ticket $t): string => $t->id, Tickets::all());
        $llm = new MockLlm(Blackboard::timeoutScript($ids));
        $metrics = new MetricsCollector('blackboard', new FixedClock([0.0, 1.0]));

        $result = Blackboard::run($llm, Tickets::all(), $metrics);

        self::assertSame([], $result->resolutions);
        self::assertSame($ids, $result->unclaimed);
    }

    // --- Hierarchical: routing to the right specialist ---------------------------

    public function testHierarchicalRoutesEachTicketToTheRightSpecialist(): void
    {
        $llm = new MockLlm(Hierarchical::script());
        $metrics = new MetricsCollector('hierarchical', new FixedClock([0.0, 1.0]));

        $result = Hierarchical::run($llm, Tickets::all(), $metrics);
        $byId = self::indexById($result->resolutions);

        self::assertSame('account-specialist', $byId['T1']->handledBy);
        self::assertSame('tech-specialist', $byId['T2']->handledBy);
        self::assertSame('billing-specialist', $byId['T3']->handledBy);
        self::assertSame('retention-specialist', $byId['T4']->handledBy);
        // Every ticket costs a classify + a QA coordination call.
        self::assertSame(8, $result->metrics->coordCalls);
    }

    /**
     * @param list<Resolution> $resolutions
     * @return array<string, Resolution>
     */
    private static function indexById(array $resolutions): array
    {
        $out = [];
        foreach ($resolutions as $r) {
            $out[$r->ticketId] = $r;
        }

        return $out;
    }
}
