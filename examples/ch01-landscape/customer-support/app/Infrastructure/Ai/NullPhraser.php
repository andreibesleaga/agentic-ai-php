<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Domain\Support\Phraser;
use App\Domain\Support\SupportDomain;

/**
 * The keyless implementation of the wording seam: no model, no network, no
 * opinion.
 *
 * Returning `null` hands every reply back to the worker's own template. This is
 * bound — instead of {@see AgentPhraser} — whenever no provider key is set, so
 * a keyless run cannot make a network call even by accident.
 */
final class NullPhraser implements Phraser
{
    public function phrase(SupportDomain $domain, string $facts): ?string
    {
        return null;
    }
}
