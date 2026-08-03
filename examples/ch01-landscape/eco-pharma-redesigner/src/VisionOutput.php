<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * Agent 1's contract: what the packaging is made of, and what the drug needs.
 * Port of `VisionOutputSchema` in `src/schemas.ts`.
 */
final readonly class VisionOutput
{
    /**
     * @param list<string> $currentMaterials    materials visible in the packaging image
     * @param list<string> $chemicalConstraints storage requirements from the spec text
     */
    public function __construct(
        public array $currentMaterials,
        public array $chemicalConstraints,
    ) {
    }

    /** @return array{currentMaterials: list<string>, chemicalConstraints: list<string>} */
    public function toArray(): array
    {
        return [
            'currentMaterials' => $this->currentMaterials,
            'chemicalConstraints' => $this->chemicalConstraints,
        ];
    }
}
