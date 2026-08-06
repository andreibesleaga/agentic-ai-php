<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\RoutingDecision;
use App\Domain\Support\Ticket;

/**
 * One customer turn, end to end — the CLI's answer to the TypeScript version's
 * stream of AG-UI events.
 *
 * `lines()` is data rather than a series of `$this->line()` calls, which is
 * precisely why the end-to-end test can assert the whole turn without capturing
 * output or stubbing a console.
 */
final readonly class Transcript
{
    /** The supervisor's acknowledgement, verbatim from the TypeScript triage node. */
    public const string HANDOFF_TEMPLATE = "I'll connect you to our %s specialist...";

    public function __construct(
        public Ticket $ticket,
        public RoutingDecision $decision,
        public WorkerReply $reply,
        public ?int $approvalId = null,
    ) {
    }

    public function handoff(): string
    {
        return sprintf(self::HANDOFF_TEMPLATE, $this->decision->domain->label());
    }

    /**
     * The printable transcript — and the assertion surface of the end-to-end test.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $agent = $this->reply->agentName;

        return [
            sprintf('Customer (%s): %s', $this->ticket->customerId, $this->ticket->message),
            '',
            sprintf(
                '[Supervisor] route: %s (confidence %.2f, via %s - %s)',
                $this->decision->domain->value,
                $this->decision->confidence,
                $this->decision->source->value,
                $this->decision->summary,
            ),
            sprintf('[Supervisor] %s', $this->handoff()),
            ...array_map(
                fn (ToolCall $call): string => sprintf('[%s] tool %s -> %s', $agent, $call->signature(), $call->result),
                $this->reply->toolCalls,
            ),
            sprintf('[%s] %s', $agent, $this->reply->text),
            ...array_map(
                static fn (string $action): string => sprintf('[%s] action: %s', $agent, $action),
                $this->reply->actionsTaken,
            ),
            sprintf('[Supervisor] resolution: %s', $this->resolution()),
        ];
    }

    private function resolution(): string
    {
        if (! $this->reply->requiresHumanApproval()) {
            return 'resolved';
        }

        return $this->approvalId === null
            ? 'pending manager approval'
            : sprintf('pending manager approval (approval #%d — run `php artisan support:approve %d`)', $this->approvalId, $this->approvalId);
    }
}
