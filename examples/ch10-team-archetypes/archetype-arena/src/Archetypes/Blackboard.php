<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena\Archetypes;

use AgenticAi\Ch10\ArchetypeArena\Agent;
use AgenticAi\Ch10\ArchetypeArena\ArchetypeResult;
use AgenticAi\Ch10\ArchetypeArena\Llm;
use AgenticAi\Ch10\ArchetypeArena\MetricsCollector;
use AgenticAi\Ch10\ArchetypeArena\Resolution;
use AgenticAi\Ch10\ArchetypeArena\Ticket;
use AgenticAi\Ch10\ArchetypeArena\TicketResolution;
use AgenticAi\Ch10\ArchetypeArena\Tickets;
use AgenticAi\Ch10\ArchetypeArena\Trace;

/**
 * Peer-to-Peer / Swarm (Blackboard) archetype (§10.1 row 4).
 *
 * All tickets are posted to a shared board. Each round every specialist bids
 * `{ticketId, confidence}` (one LLM call each — these are pure coordination);
 * the speaker-selection rule hands the ticket to the highest-confidence
 * bidder, who then resolves it. The chapter's "hard to terminate" weakness is
 * made explicit in code: there is a `maxRounds` hard stop, and if a round
 * produces no confident bid nothing gets claimed — so a pathological board
 * can burn all six rounds and still report unclaimed tickets. Mirrors TS
 * `blackboard.ts`.
 */
final class Blackboard
{
    public const int MAX_ROUNDS = 6;

    /** @param list<Ticket> $tickets */
    public static function run(Llm $llm, array $tickets, MetricsCollector $metrics): ArchetypeResult
    {
        $metrics->start();
        $team = self::buildTeam($llm);

        /** @var array<string, Ticket> $board */
        $board = [];
        foreach ($tickets as $t) {
            $board[$t->id] = $t;
        }
        $resolutions = [];
        $round = 0;

        while (count($board) > 0 && $round < self::MAX_ROUNDS) {
            $round++;
            $claimed = self::runRound($team, $board, $metrics, $round);
            if ($claimed !== null) {
                $resolutions[] = $claimed;
            }
        }

        $metrics->finish();

        return new ArchetypeResult('blackboard', $resolutions, array_keys($board), $metrics->snapshot());
    }

    /** @return array{bidders:list<array{cat:string,agent:Agent}>,resolverFor:array<string,Agent>} */
    private static function buildTeam(Llm $llm): array
    {
        $bidders = [];
        foreach (Tickets::CATEGORIES as $cat) {
            $bidders[] = ['cat' => $cat, 'agent' => Agent::make("{$cat}-specialist", self::bidPrompt($cat), $llm)];
        }
        $resolverFor = [];
        foreach (Tickets::CATEGORIES as $cat) {
            $resolverFor[$cat] = Agent::make("{$cat}-resolver", self::resolvePrompt($cat), $llm);
        }

        return ['bidders' => $bidders, 'resolverFor' => $resolverFor];
    }

    /**
     * One bidding + claim round. Mutates `$board` (removes the claimed
     * ticket, if any) and returns its Resolution, or null if nothing was
     * confidently claimed this round -- the "hard to terminate" failure mode,
     * traced either way.
     *
     * @param array{bidders:list<array{cat:string,agent:Agent}>,resolverFor:array<string,Agent>} $team
     * @param array<string,Ticket> $board
     */
    private static function runRound(array $team, array &$board, MetricsCollector $metrics, int $round): ?Resolution
    {
        $open = implode(' | ', array_map(
            static fn (Ticket $t): string => "{$t->id}: {$t->text}",
            array_values($board),
        ));

        $best = self::collectBestBid($team['bidders'], $board, $metrics, $open);
        if ($best === null || $best['confidence'] <= 0) {
            Trace::step('blackboard.round', ['round' => $round, 'claimed' => null, 'board' => count($board)]);

            return null;
        }

        $ticket = $board[$best['ticketId']];
        unset($board[$ticket->id]);

        Trace::step('blackboard.round', [
            'round' => $round,
            'claimedBy' => $best['cat'],
            'ticket' => $ticket->id,
            'confidence' => $best['confidence'],
        ]);

        return self::resolveClaim($team['resolverFor'][$best['cat']], $ticket, $metrics);
    }

    /**
     * The winning bidder actually works its ticket, and the round is traced.
     *
     * Split out of {@see self::runRound()} so that method reads as the decisions
     * it makes — who bid highest, and whether anyone bid at all — rather than
     * mixing them with the work that follows. The round's trace stays with the
     * decision, which is what it describes; this method only does the work.
     */
    private static function resolveClaim(
        Agent $resolver,
        Ticket $ticket,
        MetricsCollector $metrics,
    ): Resolution {
        $r = $resolver->ask(
            "Ticket {$ticket->id}: {$ticket->text}",
            static fn (mixed $d): TicketResolution => TicketResolution::fromArray($d),
        );
        $metrics->record($r->usage, 'resolve', $r->calls);
        $metrics->resolveTicket($ticket->id);

        return Resolution::fromTicketResolution($r->value, $resolver->role);
    }

    /**
     * Every specialist bids (pure coordination); returns the highest-confidence
     * bid for a still-open ticket, or null if none.
     *
     * @param list<array{cat:string,agent:Agent}> $bidders
     * @param array<string,Ticket> $board
     * @return array{cat:string,ticketId:string,confidence:float}|null
     */
    private static function collectBestBid(array $bidders, array $board, MetricsCollector $metrics, string $open): ?array
    {
        $best = null;
        foreach ($bidders as $b) {
            $bid = $b['agent']->ask("Open tickets: {$open}", self::validateBid(...));
            $metrics->record($bid->usage, 'coord', $bid->calls);
            if (!array_key_exists($bid->value['ticketId'], $board)) {
                continue;
            }
            $candidate = ['cat' => $b['cat'], 'ticketId' => $bid->value['ticketId'], 'confidence' => $bid->value['confidence']];
            if ($best === null || $candidate['confidence'] > $best['confidence']) {
                $best = $candidate;
            }
        }

        return $best;
    }

    private static function bidPrompt(string $cat): string
    {
        $u = strtoupper($cat);

        return "You are the {$u} specialist on a shared board. Look at the open tickets and bid on the ONE "
            . 'you are most confident you should own. Reply with JSON {ticketId, confidence} where confidence '
            . 'is 0..1 (0 = not mine).';
    }

    private static function resolvePrompt(string $cat): string
    {
        $u = strtoupper($cat);

        return "You are the {$u} specialist. You have claimed a ticket — resolve it. "
            . 'Reply with JSON {ticketId, category, priority, draftReply}.';
    }

    /** @return array{ticketId: string, confidence: float} */
    private static function validateBid(mixed $data): array
    {
        if (!is_array($data)) {
            throw new \InvalidArgumentException('(root): expected a JSON object');
        }

        return ['ticketId' => self::requireTicketId($data), 'confidence' => self::requireConfidence($data)];
    }

    /** @param array<array-key,mixed> $data */
    private static function requireTicketId(array $data): string
    {
        $ticketId = $data['ticketId'] ?? null;
        if (!is_string($ticketId) || $ticketId === '') {
            throw new \InvalidArgumentException('ticketId: expected a non-empty string');
        }

        return $ticketId;
    }

    /** @param array<array-key,mixed> $data */
    private static function requireConfidence(array $data): float
    {
        $confidence = $data['confidence'] ?? null;
        // Live models occasionally stringify numbers ("0.8") — coerce numeric strings.
        if (is_string($confidence) && is_numeric(trim($confidence))) {
            $confidence = (float) trim($confidence);
        }
        if (!is_int($confidence) && !is_float($confidence)) {
            throw new \InvalidArgumentException('confidence: expected a number');
        }

        return (float) $confidence;
    }

    /**
     * Default offline script: four rounds, each claiming one ticket, board empties.
     *
     * @return list<string>
     */
    public static function script(): array
    {
        $bid = static fn (string $id, float $c): string => (string) json_encode(['ticketId' => $id, 'confidence' => $c]);
        $res = static fn (string $id, string $cat, int $p, string $reply): string => (string) json_encode([
            'ticketId' => $id,
            'category' => $cat,
            'priority' => $p,
            'draftReply' => $reply,
        ]);

        return [
            // Round 1 — account/T1 wins (0.9)
            $bid('T1', 0.9), $bid('T2', 0.8), $bid('T3', 0.7), $bid('T4', 0.6),
            $res('T1', 'account', 2, "Reset link sent — you'll be back in within minutes."),
            // Round 2 — tech/T2 wins (0.85)
            $bid('T2', 0.1), $bid('T2', 0.85), $bid('T3', 0.7), $bid('T4', 0.6),
            $res('T2', 'technical', 1, 'Null in OrderService.summarize after the deploy; patch out today.'),
            // Round 3 — billing/T3 wins (0.75)
            $bid('T3', 0.1), $bid('T3', 0.2), $bid('T3', 0.75), $bid('T4', 0.6),
            $res('T3', 'billing', 1, 'Duplicate charge confirmed and refunded.'),
            // Round 4 — retention/T4 wins (0.7)
            $bid('T4', 0.1), $bid('T4', 0.1), $bid('T4', 0.1), $bid('T4', 0.7),
            $res('T4', 'retention', 1, "Export bug escalated and a goodwill credit applied — let's fix this together."),
        ];
    }

    /**
     * Pathological offline script: every specialist bids confidence 0 every
     * round, so nothing is ever claimed. The run burns all `MAX_ROUNDS` and
     * reports every ticket as unclaimed — the "hard to terminate" weakness,
     * made testable.
     *
     * @param list<string> $ticketIds
     * @return list<string>
     */
    public static function timeoutScript(array $ticketIds): array
    {
        $bid = static fn (string $id): string => (string) json_encode(['ticketId' => $id, 'confidence' => 0]);
        $out = [];
        $bidsPerRound = count(Tickets::CATEGORIES);
        for ($r = 0; $r < self::MAX_ROUNDS; $r++) {
            for ($i = 0; $i < $bidsPerRound; $i++) {
                $out[] = $bid($ticketIds[$i % count($ticketIds)]);
            }
        }

        return $out;
    }
}
