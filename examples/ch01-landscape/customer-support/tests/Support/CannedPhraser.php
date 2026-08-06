<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Support\Phraser;
use App\Domain\Support\SupportDomain;

/**
 * The live wording arm, without a provider: it returns a fixed sentence and
 * records the facts it was handed, so a test can assert that the model was
 * offered facts and never a decision.
 */
final class CannedPhraser implements Phraser
{
    /** @var list<string> */
    public array $factsSeen = [];

    public function __construct(private readonly ?string $answer)
    {
    }

    public function phrase(SupportDomain $domain, string $facts): ?string
    {
        $this->factsSeen[] = $facts;

        return $this->answer;
    }
}
