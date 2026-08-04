<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\Router;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;

/**
 * The supervisor: one classifier, one dispatch table, one transcript.
 *
 * The TypeScript original builds this out of a LangGraph `StateGraph` — a
 * triage node, four worker nodes, conditional edges, a `MemorySaver`
 * checkpointer. This port is a plain use case, because at Chapter 1 the graph
 * library is scenery: what a reader needs to see is that a supervisor
 * *classifies* and *delegates*, and that both halves are ordinary code they
 * could have written. Chapter 17 is where the graph earns its keep.
 *
 * What is NOT scenery, and is the reason this chapter is the one that uses
 * Laravel: the live `Router` delegates through laravel/ai's sub-agents-as-tools,
 * so the route is decided by which specialist agent the supervisor agent chose
 * to call. See `App\Infrastructure\Ai\SupervisorRouter`.
 */
final readonly class HandleSupportMessage
{
    /** @var array<string, Worker> */
    private array $workers;

    /**
     * @param  iterable<Worker>  $workers
     */
    public function __construct(
        private Router $router,
        private ApprovalRepository $approvals,
        iterable $workers,
    ) {
        $table = [];

        foreach ($workers as $worker) {
            $table[$worker->domain()->value] = $worker;
        }

        $this->workers = $table;
    }

    public function __invoke(Ticket $ticket): Transcript
    {
        $decision = $this->router->route($ticket);
        $reply = $this->workerFor($decision->domain)->handle($ticket);

        $approval = $reply->approval;
        $saved = $approval === null ? null : $this->approvals->save($approval);

        return new Transcript($ticket, $decision, $reply, $saved?->id);
    }

    private function workerFor(SupportDomain $domain): Worker
    {
        return $this->workers[$domain->value]
            ?? $this->workers[SupportDomain::default()->value]
            ?? throw new NoWorkerRegistered($domain);
    }
}
