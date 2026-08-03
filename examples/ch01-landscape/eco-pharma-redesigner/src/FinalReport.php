<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * Agents 3+4's contract: the auditable record of what was rejected and why.
 * Port of `FinalReportSchema` in `src/schemas.ts`.
 */
final readonly class FinalReport
{
    /** @param list<RejectedProposal> $rejectedProposals */
    public function __construct(
        public VisionOutput $originalState,
        public array $rejectedProposals,
        public ApprovedRedesign $approvedRedesign,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'originalState' => $this->originalState->toArray(),
            'rejectedProposals' => array_map(
                static fn (RejectedProposal $rejected): array => $rejected->toArray(),
                $this->rejectedProposals,
            ),
            'approvedRedesign' => $this->approvedRedesign->toArray(),
        ];
    }
}
