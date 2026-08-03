<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * Agent 2's contract: substitute materials, each with a score and a reason.
 * Port of `ESGOutputSchema` in `src/schemas.ts`.
 */
final readonly class EsgOutput
{
    /** @param list<Proposal> $proposedAlternatives */
    public function __construct(public array $proposedAlternatives)
    {
    }

    /** @return array{proposedAlternatives: list<array{material: string, reasoning: string, sustainabilityScore: float}>} */
    public function toArray(): array
    {
        return [
            'proposedAlternatives' => array_map(
                static fn (Proposal $proposal): array => $proposal->toArray(),
                $this->proposedAlternatives,
            ),
        ];
    }

    /** @return list<string> the material names, for the console summary */
    public function materials(): array
    {
        return array_map(static fn (Proposal $proposal): string => $proposal->material, $this->proposedAlternatives);
    }

    /**
     * The proposals as compact JSON, for interpolation into the auditor prompt.
     * Byte-comparable with the TypeScript original's
     * `JSON.stringify(proposals.proposedAlternatives)` — note PHP renders a
     * whole-number float as `9`, exactly as `JSON.stringify` does.
     */
    public function toPromptJson(): string
    {
        return json_encode(
            $this->toArray()['proposedAlternatives'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }
}
