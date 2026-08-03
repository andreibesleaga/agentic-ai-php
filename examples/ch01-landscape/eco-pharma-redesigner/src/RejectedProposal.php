<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/** A proposal the auditor threw out, and the constraint it violated. */
final readonly class RejectedProposal
{
    public function __construct(
        public string $material,
        public string $rejectionReason,
    ) {
    }

    /** @return array{material: string, rejectionReason: string} */
    public function toArray(): array
    {
        return ['material' => $this->material, 'rejectionReason' => $this->rejectionReason];
    }
}
