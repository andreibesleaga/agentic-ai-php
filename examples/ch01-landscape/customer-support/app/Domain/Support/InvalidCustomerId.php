<?php

declare(strict_types=1);

namespace App\Domain\Support;

use InvalidArgumentException;

final class InvalidCustomerId extends InvalidArgumentException implements SupportException
{
    public static function for(string $value): self
    {
        return new self(sprintf('"%s" is not a customer id (expected CLT-000).', $value));
    }
}
