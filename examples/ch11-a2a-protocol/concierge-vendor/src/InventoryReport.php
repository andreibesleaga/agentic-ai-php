<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\Models\Artifact;
use A2A\Models\DataPart;
use A2A\Models\TextPart;

/**
 * Turns an inbound Message's Parts into the Artifact the Vendor returns — the
 * body of `runInventoryExecutor()` in `src/vendor.ts`.
 *
 * It lives apart from {@see InventoryAgentExecutor} because A2A reaches the
 * agent through two different doors (`message/send` and `message/stream`) and
 * both must produce byte-identical Artifacts.
 *
 * The Artifact always carries two Parts: a `text` Part written by the model or
 * the offline template, and a `data` Part that is the same either way.
 */
final readonly class InventoryReport
{
    /** Artifact name, verbatim from vendor.ts. */
    public const string NAME = 'inventory-status';

    public function __construct(private Llm $llm)
    {
    }

    /** @param array<mixed> $parts the inbound Message's Parts, as the SDK hydrated them */
    public function forParts(array $parts): Artifact
    {
        $facts = InventoryFacts::fromParts($parts);

        return new Artifact(
            // Deterministic id: there is one Artifact per Task here, so the
            // name is already unique within the Task and the bytes stay
            // diffable against the TypeScript original's frames.
            artifactId: self::NAME,
            parts: [
                new TextPart($this->llm->summarizeInventory($facts)),
                new DataPart($facts->toArray()),
            ],
            name: self::NAME,
        );
    }
}
