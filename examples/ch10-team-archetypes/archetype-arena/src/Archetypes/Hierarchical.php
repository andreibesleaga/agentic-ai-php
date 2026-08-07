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
 * Hierarchical / Boss-Worker archetype (§10.1 row 1).
 *
 * A supervisor LLM classifies each ticket and delegates it to the matching
 * specialist worker; the worker drafts the reply; the supervisor does a final
 * QA pass and assembles the batch report. The bottleneck the chapter warns
 * about is visible directly in the metrics: the supervisor participates in
 * *every* ticket (a classify + a QA call each), so coordination calls scale
 * with the workload even though only one worker touches each ticket.
 * Mirrors TS `hierarchical.ts`.
 */
final class Hierarchical
{
    /** category => the specialist role that owns it. */
    private const array SPECIALIST_ROLE = [
        'account' => 'account-specialist',
        'technical' => 'tech-specialist',
        'billing' => 'billing-specialist',
        'retention' => 'retention-specialist',
    ];

    private const array SPECIALIST_PROMPT = [
        'account' => 'You are the ACCOUNT specialist. Resolve login/password/access tickets. '
            . 'Reply with JSON {ticketId, category, priority, draftReply}.',
        'technical' => 'You are the TECHNICAL specialist. Diagnose API/500/stack-trace tickets. '
            . 'Reply with JSON {ticketId, category, priority, draftReply}.',
        'billing' => 'You are the BILLING specialist. Resolve charges/refund tickets. '
            . 'Reply with JSON {ticketId, category, priority, draftReply}.',
        'retention' => 'You are the RETENTION specialist. Handle churn/cancellation tickets. '
            . 'Reply with JSON {ticketId, category, priority, draftReply}.',
    ];

    private const string SUPERVISOR_PROMPT = 'You are the SUPERVISOR of a support team. Classify the ticket into '
        . 'one of {account, technical, billing, retention} and set priority 1 (highest)..3. '
        . 'Reply with JSON {category, priority}.';

    private const string QA_PROMPT = 'You are the SUPERVISOR doing a QA pass on a drafted reply. '
        . 'Reply with JSON {approved: boolean, notes?: string}.';

    /** @param list<Ticket> $tickets */
    public static function run(Llm $llm, array $tickets, MetricsCollector $metrics): ArchetypeResult
    {
        $metrics->start();
        $team = [
            'llm' => $llm,
            'supervisor' => Agent::make('supervisor', self::SUPERVISOR_PROMPT, $llm),
            'qaAgent' => Agent::make('supervisor-qa', self::QA_PROMPT, $llm),
        ];
        $resolutions = [];

        // Supervisor is the serial bottleneck: tickets are processed one at a time.
        foreach ($tickets as $t) {
            $resolutions[] = self::resolveTicket($team, $metrics, $t);
            $metrics->resolveTicket($t->id);
        }

        $metrics->finish();

        return new ArchetypeResult('hierarchical', $resolutions, [], $metrics->snapshot());
    }

    /** @param array{llm:Llm,supervisor:Agent,qaAgent:Agent} $team */
    private static function resolveTicket(array $team, MetricsCollector $metrics, Ticket $t): Resolution
    {
        $cls = $team['supervisor']->ask("Ticket {$t->id}: {$t->text}", self::validateClassification(...));
        $metrics->record($cls->usage, 'coord', $cls->calls);
        $category = $cls->value['category'];
        $priority = $cls->value['priority'];
        $role = self::SPECIALIST_ROLE[$category];
        Trace::step('supervisor.classify', ['ticket' => $t->id, 'category' => $category, 'to' => $role]);

        $specialist = Agent::make($role, self::SPECIALIST_PROMPT[$category], $team['llm']);
        $draft = $specialist->ask(
            "Ticket {$t->id}: {$t->text}\nCategory: {$category}, priority: {$priority}. "
            . 'Return the full resolution.',
            static fn (mixed $d): TicketResolution => TicketResolution::fromArray($d),
        );
        $metrics->record($draft->usage, 'resolve', $draft->calls);

        $qa = $team['qaAgent']->ask("Ticket {$t->id} draft: {$draft->value->draftReply}", self::validateQa(...));
        $metrics->record($qa->usage, 'coord', $qa->calls);
        Trace::step('supervisor.qa', ['ticket' => $t->id, 'approved' => $qa->value['approved']]);

        return Resolution::fromTicketResolution($draft->value, $role);
    }

    /** @return array{category: string, priority: int} */
    private static function validateClassification(mixed $data): array
    {
        if (!is_array($data)) {
            throw new \InvalidArgumentException('(root): expected a JSON object');
        }
        $category = $data['category'] ?? null;
        if (!in_array($category, Tickets::CATEGORIES, true)) {
            throw new \InvalidArgumentException('category: expected one of ' . implode(', ', Tickets::CATEGORIES));
        }
        $priority = $data['priority'] ?? null;
        // Live models occasionally stringify numbers ("2") — coerce digit-strings.
        if (is_string($priority) && preg_match('/^\d+$/', trim($priority)) === 1) {
            $priority = (int) trim($priority);
        }
        if (!in_array($priority, [1, 2, 3], true)) {
            throw new \InvalidArgumentException('priority: expected one of 1, 2, 3');
        }

        return ['category' => $category, 'priority' => $priority];
    }

    /** @return array{approved: bool, notes: ?string} */
    private static function validateQa(mixed $data): array
    {
        if (!is_array($data) || !array_key_exists('approved', $data) || !is_bool($data['approved'])) {
            throw new \InvalidArgumentException('approved: expected a boolean');
        }
        $notes = $data['notes'] ?? null;

        return ['approved' => $data['approved'], 'notes' => is_string($notes) ? $notes : null];
    }

    /**
     * Default offline script: per ticket -> classify, specialist draft, QA.
     *
     * @return list<string>
     */
    public static function script(): array
    {
        $plan = [
            ['id' => 'T1', 'category' => 'account', 'priority' => 2,
                'reply' => "Sent you a password-reset link; you'll be back in shortly."],
            ['id' => 'T2', 'category' => 'technical', 'priority' => 1,
                'reply' => 'Reproduced the 500; null-guarding OrderService.summarize, patch shipping today.'],
            ['id' => 'T3', 'category' => 'billing', 'priority' => 1,
                'reply' => 'Confirmed the duplicate charge; refund issued, 3-5 business days.'],
            ['id' => 'T4', 'category' => 'retention', 'priority' => 1,
                'reply' => "Escalated the export bug to eng and applied a goodwill credit — let's keep you."],
        ];

        $out = [];
        foreach ($plan as $p) {
            $out[] = (string) json_encode(['category' => $p['category'], 'priority' => $p['priority']]);
            $out[] = (string) json_encode([
                'ticketId' => $p['id'],
                'category' => $p['category'],
                'priority' => $p['priority'],
                'draftReply' => $p['reply'],
            ]);
            $out[] = (string) json_encode(['approved' => true]);
        }

        return $out;
    }
}
