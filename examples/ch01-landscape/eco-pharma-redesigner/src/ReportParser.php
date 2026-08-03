<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * Validates the auditor's report — the one nested contract in the pipeline, and
 * the only one whose shape contains another agent's output verbatim.
 *
 * It is a separate class from {@see SchemaParser} for exactly that reason: the
 * report is three sub-shapes (`originalState`, `rejectedProposals`,
 * `approvedRedesign`) rather than one, and folding it in would leave a single
 * class responsible for every contract in the example.
 */
final readonly class ReportParser
{
    public function __construct(private JsonShape $shape = new JsonShape())
    {
    }

    /** @param array<string, mixed> $object the already-narrowed report object */
    public function parse(VisionOutput $originalState, array $object): FinalReport
    {
        $approved = $this->shape->object($object['approvedRedesign'] ?? null, 'FinalReport.approvedRedesign');

        return new FinalReport(
            originalState: $originalState,
            rejectedProposals: $this->rejectedProposals($object),
            approvedRedesign: new ApprovedRedesign(
                material: $this->shape->text($approved, 'material', 'FinalReport.approvedRedesign'),
                justification: $this->shape->text($approved, 'justification', 'FinalReport.approvedRedesign'),
            ),
        );
    }

    /**
     * @param  array<string, mixed>   $object
     * @return list<RejectedProposal>
     */
    private function rejectedProposals(array $object): array
    {
        $rejected = [];
        foreach ($this->shape->objectList($object, 'rejectedProposals', 'FinalReport') as $index => $item) {
            $where = "FinalReport.rejectedProposals[{$index}]";
            $rejected[] = new RejectedProposal(
                material: $this->shape->text($item, 'material', $where),
                rejectionReason: $this->shape->text($item, 'rejectionReason', $where),
            );
        }

        return $rejected;
    }
}
