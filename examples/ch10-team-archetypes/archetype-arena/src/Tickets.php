<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * The shared workload (ch10 §10.4 "no archetype dominates").
 *
 * Four support tickets, each chosen so a different archetype gets to shine:
 * a trivial one (round-robin's throughput), a hard technical one
 * (hierarchical's specialisation), a clear-cut billing one, and a contested
 * retention-vs-bug judgment call (consensus's accuracy under dispute).
 * Mirrors TS `TICKETS` / `CATEGORIES` / `EXPECTED_CATEGORY` (tickets.ts).
 */
final class Tickets
{
    /** The four canonical categories a resolution can be filed under. */
    public const array CATEGORIES = ['account', 'technical', 'billing', 'retention'];

    /** "Ground-truth" category per ticket — used by trace/notes, not asserts. */
    public const array EXPECTED_CATEGORY = [
        'T1' => 'account',
        'T2' => 'technical',
        'T3' => 'billing',
        'T4' => 'retention',
    ];

    /** @return list<Ticket> */
    public static function all(): array
    {
        return [
            new Ticket('T1', "I forgot my password, can't log in."),
            new Ticket(
                'T2',
                "GET /v2/orders returns 500 since yesterday's deploy, here's the stack trace: "
                . "TypeError: cannot read 'total' of undefined at OrderService.summarize.",
            ),
            new Ticket('T3', 'I was charged twice this month — refund the duplicate.'),
            new Ticket('T4', 'Your product is terrible; cancelling unless you fix the export bug this week.'),
        ];
    }
}
