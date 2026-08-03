<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/** One substitute material the ESG agent put forward, with its reason and score. */
final readonly class Proposal
{
    /** @param float $sustainabilityScore 1–10; a float because zod's `z.number()` is not integer-only */
    public function __construct(
        public string $material,
        public string $reasoning,
        public float $sustainabilityScore,
    ) {
    }

    /** @return array{material: string, reasoning: string, sustainabilityScore: float} */
    public function toArray(): array
    {
        return [
            'material' => $this->material,
            'reasoning' => $this->reasoning,
            'sustainabilityScore' => $this->sustainabilityScore,
        ];
    }
}
