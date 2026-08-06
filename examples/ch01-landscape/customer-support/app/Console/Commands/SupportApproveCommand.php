<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Support\DecideApproval;
use App\Domain\Support\Approval;
use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\ApprovalState;
use App\Domain\Support\SupportException;
use App\Infrastructure\Eloquent\SqliteStore;
use Illuminate\Console\Command;

/**
 * The human half of the human-in-the-loop.
 *
 * `php artisan support:approve` lists what is waiting; `support:approve 1`
 * releases a refund; `support:approve 1 --reject` refuses it. This is the CLI
 * equivalent of the TypeScript original's manager approval page.
 *
 * laravel/ai 0.10 ships a tool-approval primitive of its own
 * (`Contracts\Approvable` + `Approvals\Decisions`), but it pauses and resumes a
 * live provider run inside one process. A refund waiting overnight needs a row,
 * so this stays hand-rolled — as it is in the TypeScript version.
 */
final class SupportApproveCommand extends Command
{
    protected $signature = 'support:approve
        {id? : The approval id (omit to list everything pending)}
        {--reject : Reject instead of approving}';

    protected $description = 'List, approve or reject the refunds waiting for a human';

    public function handle(DecideApproval $decide, ApprovalRepository $approvals, SqliteStore $store): int
    {
        $store->ensureReady();

        $id = $this->argument('id');

        if (! is_string($id) || $id === '') {
            return $this->listPending($approvals);
        }

        return $this->decide($decide, (int) $id);
    }

    private function decide(DecideApproval $decide, int $id): int
    {
        $state = $this->option('reject') ? ApprovalState::Rejected : ApprovalState::Approved;

        try {
            $approval = $decide($id, $state);
        } catch (SupportException $e) {
            // Typed domain failures only: a bug in the framework still escapes.
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf(
            'Approval #%d for order #%d (%s) is now %s.',
            $id,
            $approval->orderId,
            $approval->formattedAmount(),
            $approval->state->value,
        ));

        return self::SUCCESS;
    }

    private function listPending(ApprovalRepository $approvals): int
    {
        $pending = $approvals->pending();

        if ($pending === []) {
            $this->line('Nothing is waiting for approval.');

            return self::SUCCESS;
        }

        $this->table(
            ['id', 'customer', 'order', 'amount', 'requested'],
            array_map(static fn (Approval $a): array => [
                $a->id,
                $a->customerId->value,
                $a->orderId,
                $a->formattedAmount(),
                $a->requestedAt->format('Y-m-d H:i'),
            ], $pending),
        );

        return self::SUCCESS;
    }
}
