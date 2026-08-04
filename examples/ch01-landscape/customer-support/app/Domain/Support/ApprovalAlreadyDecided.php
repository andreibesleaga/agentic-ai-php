<?php

declare(strict_types=1);

namespace App\Domain\Support;

final class ApprovalAlreadyDecided extends SupportException
{
    public static function for(?int $id, ApprovalState $state): self
    {
        return new self(sprintf(
            'Approval #%s is already %s.',
            $id ?? '?',
            $state->value,
        ));
    }
}
