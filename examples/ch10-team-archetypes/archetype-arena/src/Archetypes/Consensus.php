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
 * Consensus / Voting archetype (§10.1 row 2).
 *
 * Three generalist agents independently propose a full `TicketResolution` for
 * each ticket; a majority vote on the *category* decides, and the winning
 * proposer's reply is used. A 3-way split (no majority) is broken by a single
 * moderator call. The chapter's stated weakness — ~3x the token cost — is not
 * asserted in prose here, it simply falls out of the metrics: three
 * resolution calls per ticket instead of one. Mirrors TS `consensus.ts`.
 */
final class Consensus
{
    private const GENERALIST_PROMPT = 'You are a generalist support agent. Independently resolve the ticket: '
        . 'pick a category from {account, technical, billing, retention}, a priority 1..3, and draft a reply. '
        . 'Reply with JSON {ticketId, category, priority, draftReply}.';

    private const MODERATOR_PROMPT = 'You are the moderator. The panel split three ways with no majority. '
        . 'Pick the single best category from the candidates. Reply with JSON {category}.';

    private const N_VOTERS = 3;

    /**
     * Pure vote tally: a category wins only with a strict plurality; a full
     * split ties (null winner).
     *
     * @param list<string> $categories
     * @return array{winner: ?string, counts: array<string, int>}
     */
    public static function tallyVote(array $categories): array
    {
        $counts = [];
        foreach ($categories as $c) {
            $counts[$c] = ($counts[$c] ?? 0) + 1;
        }

        $max = 0;
        $leaders = [];
        foreach ($categories as $c) {
            $n = $counts[$c];
            if ($n > $max) {
                $max = $n;
                $leaders = [$c];
            } elseif ($n === $max && !in_array($c, $leaders, true)) {
                $leaders[] = $c;
            }
        }

        return ['winner' => count($leaders) === 1 ? $leaders[0] : null, 'counts' => $counts];
    }

    /** @param list<Ticket> $tickets */
    public static function run(Llm $llm, array $tickets, MetricsCollector $metrics): ArchetypeResult
    {
        $metrics->start();
        $voters = [];
        for ($i = 0; $i < self::N_VOTERS; $i++) {
            $voters[] = Agent::make('generalist-' . ($i + 1), self::GENERALIST_PROMPT, $llm);
        }
        $moderator = Agent::make('moderator', self::MODERATOR_PROMPT, $llm);
        $resolutions = [];

        foreach ($tickets as $t) {
            /** @var list<array{resolution: TicketResolution, handledBy: string}> $proposals */
            $proposals = [];
            foreach ($voters as $v) {
                $p = $v->ask("Ticket {$t->id}: {$t->text}", static fn (mixed $d): TicketResolution => TicketResolution::fromArray($d));
                $metrics->record($p->usage, 'resolve', $p->calls);
                $proposals[] = ['resolution' => $p->value, 'handledBy' => $v->role];
            }

            $tally = self::tallyVote(array_map(static fn (array $p): string => $p['resolution']->category, $proposals));
            $winningCategory = $tally['winner'];

            if ($winningCategory === null) {
                $cands = implode(', ', array_unique(array_map(
                    static fn (array $p): string => $p['resolution']->category,
                    $proposals,
                )));
                $m = $moderator->ask("Ticket {$t->id} split between: {$cands}", self::validateModeration(...));
                $metrics->record($m->usage, 'coord', $m->calls);
                $winningCategory = $m->value['category'];
                Trace::step('consensus.moderate', ['ticket' => $t->id, 'pick' => $winningCategory]);
            } else {
                Trace::step('consensus.vote', ['ticket' => $t->id, 'winner' => $winningCategory, 'counts' => $tally['counts']]);
            }

            $winner = null;
            foreach ($proposals as $p) {
                if ($p['resolution']->category === $winningCategory) {
                    $winner = $p;
                    break;
                }
            }
            $winner ??= $proposals[0];

            $resolutions[] = new Resolution(
                $t->id,
                $winningCategory,
                $winner['resolution']->priority,
                $winner['resolution']->draftReply,
                $winner['handledBy'],
            );
            $metrics->resolveTicket($t->id);
        }

        $metrics->finish();

        return new ArchetypeResult('consensus', $resolutions, [], $metrics->snapshot());
    }

    /** @return array{category: string} */
    private static function validateModeration(mixed $data): array
    {
        $category = is_array($data) ? ($data['category'] ?? null) : null;
        if (!in_array($category, Tickets::CATEGORIES, true)) {
            throw new \InvalidArgumentException('category: expected one of ' . implode(', ', Tickets::CATEGORIES));
        }

        return ['category' => $category];
    }

    /**
     * Default offline script: three proposals per ticket, clear majorities.
     *
     * @return list<string>
     */
    public static function script(): array
    {
        $proposal = static fn (string $id, string $category, int $priority, string $reply): string => (string) json_encode([
            'ticketId' => $id,
            'category' => $category,
            'priority' => $priority,
            'draftReply' => $reply,
        ]);

        return [
            // T1 — 3-0 account
            $proposal('T1', 'account', 2, "Reset link sent; you'll be logged in again shortly."),
            $proposal('T1', 'account', 2, 'Password reset triggered — check your inbox.'),
            $proposal('T1', 'account', 3, 'Follow the reset email to regain access.'),
            // T2 — 3-0 technical
            $proposal('T2', 'technical', 1, 'The 500 is a null OrderService.summarize; fix in progress.'),
            $proposal('T2', 'technical', 1, 'Regression from the deploy; patch shipping today.'),
            $proposal('T2', 'technical', 2, 'Confirmed the stack trace; hot-fixing the null path.'),
            // T3 — 3-0 billing
            $proposal('T3', 'billing', 1, 'Duplicate charge confirmed; refund issued.'),
            $proposal('T3', 'billing', 1, 'Refunding the second charge now, 3-5 days.'),
            $proposal('T3', 'billing', 2, 'Second charge reversed; sorry for the trouble.'),
            // T4 — 2-1 (retention wins over billing) — the contested ticket
            $proposal('T4', 'retention', 1, 'We hear you — export bug escalated and a credit applied. Stay?'),
            $proposal('T4', 'retention', 1, "Cancelling this bug to eng now; here's a goodwill credit."),
            $proposal('T4', 'billing', 2, 'I can process the cancellation and prorate the refund.'),
        ];
    }
}
