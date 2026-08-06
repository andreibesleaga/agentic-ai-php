<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\Approval;
use App\Domain\Support\ApprovalAlreadyDecided;
use App\Domain\Support\ApprovalNotFound;
use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\ApprovalState;
use Psr\Clock\ClockInterface;

/**
 * The human half of the human-in-the-loop: a manager approves or rejects a
 * refund that the billing worker refused to grant on its own.
 *
 * The clock is injected rather than read, so the test asserts a real timestamp
 * instead of asserting "roughly now".
 */
final readonly class DecideApproval
{
    public function __construct(
        private ApprovalRepository $approvals,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApprovalNotFound
     * @throws ApprovalAlreadyDecided
     */
    public function __invoke(int $id, ApprovalState $state): Approval
    {
        $approval = $this->approvals->find($id) ?? throw ApprovalNotFound::for($id);

        return $this->approvals->save($approval->decide($state, $this->clock->now()));
    }
}
