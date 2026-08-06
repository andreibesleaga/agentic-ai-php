<?php

declare(strict_types=1);

namespace App\Domain\Support;

use RuntimeException;

final class ApprovalNotFound extends RuntimeException implements SupportException
{
    public static function for(int $id): self
    {
        return new self(sprintf('Approval #%d does not exist.', $id));
    }
}
