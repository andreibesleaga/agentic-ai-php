<?php

declare(strict_types=1);

namespace App\Domain\Support;

use DomainException;

final class ApprovalAlreadyDecided extends DomainException implements SupportException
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
