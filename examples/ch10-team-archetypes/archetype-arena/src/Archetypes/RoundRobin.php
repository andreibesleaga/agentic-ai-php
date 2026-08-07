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
use AgenticAi\Ch10\ArchetypeArena\Trace;

/**
 * Round-Robin / Dispatcher archetype (§10.1 row 3).
 *
 * A deterministic rotation deals the tickets across a flat pool of identical
 * generalist workers — and crucially there is *no LLM in the dispatch step*:
 * that cheapness is the whole point. In the TS original workers run in
 * parallel and share no state; here the fan-out is **sequential** (PHP has no
 * cheap in-process concurrency — a documented simplification; the
 * dispatch/rotation logic is byte-for-byte identical, only wall-clock
 * concurrency drops, and the metrics table reports that honestly). The
 * trade-off the chapter names shows up on T4: a generalist
 * with no retention specialisation writes the weaker answer.
 * Mirrors TS `round-robin.ts`.
 */
final class RoundRobin
{
    private const string WORKER_PROMPT = 'You are a generalist support worker in a flat pool. Resolve whatever ticket '
        . 'you are handed. Reply with JSON {ticketId, category, priority, draftReply}.';

    public const int N_WORKERS = 3;

    /**
     * Pure, LLM-free dispatch: ticket i -> worker (i mod workerCount), 0-based.
     *
     * @param list<Ticket> $tickets
     * @return list<array{ticket: Ticket, worker: int}>
     */
    public static function dispatch(array $tickets, int $workerCount = self::N_WORKERS): array
    {
        $out = [];
        foreach (array_values($tickets) as $i => $t) {
            $out[] = ['ticket' => $t, 'worker' => $i % $workerCount];
        }

        return $out;
    }

    /** @param list<Ticket> $tickets */
    public static function run(Llm $llm, array $tickets, MetricsCollector $metrics): ArchetypeResult
    {
        $metrics->start();
        $workers = [];
        for ($i = 0; $i < self::N_WORKERS; $i++) {
            $workers[] = Agent::make('worker-' . ($i + 1), self::WORKER_PROMPT, $llm);
        }
        $assignments = self::dispatch($tickets, self::N_WORKERS);

        $resolutions = [];
        foreach ($assignments as $a) {
            $agent = $workers[$a['worker']];
            $ticket = $a['ticket'];
            Trace::step('dispatch', ['ticket' => $ticket->id, 'to' => $agent->role]);
            $r = $agent->ask(
                "Ticket {$ticket->id}: {$ticket->text}",
                static fn (mixed $d): TicketResolution => TicketResolution::fromArray($d),
            );
            $metrics->record($r->usage, 'resolve', $r->calls);
            $resolutions[] = Resolution::fromTicketResolution($r->value, $agent->role);
            $metrics->resolveTicket($ticket->id);
        }

        $metrics->finish();

        return new ArchetypeResult('round-robin', $resolutions, [], $metrics->snapshot());
    }

    /**
     * Default offline script: one resolution per ticket, in dispatch order.
     *
     * @return list<string>
     */
    public static function script(): array
    {
        $r = static fn (string $id, string $category, int $priority, string $reply): string => (string) json_encode([
            'ticketId' => $id,
            'category' => $category,
            'priority' => $priority,
            'draftReply' => $reply,
        ]);

        return [
            $r('T1', 'account', 2, "Here's your password reset link — you're all set."),
            $r('T2', 'technical', 1, 'Looks like a 500 on /v2/orders; forwarding to engineering.'),
            $r('T3', 'billing', 1, 'I see the duplicate charge; a refund is on its way.'),
            // W1 again, generalist — weaker retention answer (no specialisation): the teachable artifact.
            $r('T4', 'billing', 2, "I can cancel your account and refund this period if you'd like."),
        ];
    }
}
