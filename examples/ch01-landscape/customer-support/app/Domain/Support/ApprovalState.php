<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The human-in-the-loop state machine. Three states, one legal transition each,
 * both enforced by {@see Approval::decide()}.
 */
enum ApprovalState: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
