<?php

declare(strict_types=1);

namespace App\Domain\Support;

final class InvalidCustomerId extends SupportException
{
    public static function for(string $value): self
    {
        return new self(sprintf('"%s" is not a customer id (expected CLT-000).', $value));
    }
}
