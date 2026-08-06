<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\SupportDomain;
use App\Domain\Support\SupportException;
use LogicException;

/**
 * A wiring error, not a runtime condition: the dispatch table is built once at
 * boot, so this can only fire if a domain was added without a worker.
 */
final class NoWorkerRegistered extends LogicException implements SupportException
{
    public function __construct(SupportDomain $domain)
    {
        parent::__construct(sprintf('No worker is registered for the "%s" domain.', $domain->value));
    }
}
