<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\Phraser;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;

/**
 * Port of the TypeScript `faq.workflow.ts`, minus its RAG lookup: the
 * generalist answers from a fixed coverage table and owns the "no idea where
 * this goes" case.
 *
 * It touches no repository, which is why it is the safe default: an
 * unclassifiable message can always be answered.
 */
final readonly class TriageWorker implements Worker
{
    public const string NAME = 'Triage Specialist';

    /** The warranty coverage blurbs, verbatim from the TypeScript `entities/warranty.ts`. */
    public const array WARRANTY_COVERAGE = [
        'basic' => 'Manufacturing defects only, parts replacement',
        'extended' => 'Parts and labor coverage, excluding accidental damage',
        'premium' => 'Full coverage: parts, labor, accidental damage, and shipping',
    ];

    public function __construct(private Phraser $phraser)
    {
    }

    public function domain(): SupportDomain
    {
        return SupportDomain::Triage;
    }

    public function handle(Ticket $ticket): WorkerReply
    {
        $tiers = self::tiers();

        $template = sprintf(
            "Here's how our warranty tiers compare: %s. "
                .'If this turns out to be a billing or a hardware matter, '
                ."say so and I'll hand you to that specialist.",
            $tiers,
        );

        $facts = sprintf("Customer message: \"%s\"\nWarranty tiers: %s.", $ticket->message, $tiers);

        return new WorkerReply(
            agentName: self::NAME,
            text: $this->phraser->phrase($this->domain(), $facts) ?? $template,
            actionsTaken: ['Answered from the coverage table'],
        );
    }

    public static function tiers(): string
    {
        $parts = [];

        foreach (self::WARRANTY_COVERAGE as $tier => $cover) {
            $parts[] = sprintf('%s — %s', $tier, $cover);
        }

        return implode('; ', $parts);
    }
}
