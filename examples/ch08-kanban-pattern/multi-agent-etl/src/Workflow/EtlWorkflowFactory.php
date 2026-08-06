<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Workflow;

use AgenticAi\Ch08\MultiAgentEtl\EtlTeam;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\EtlTasks;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes\AuditNode;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes\ExtractInvoiceNode;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes\ExtractPricingNode;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes\HumanValidationNode;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Nodes\TransformNode;
use NeuronAI\Workflow\NodeInterface;
use NeuronAI\Workflow\WorkflowState;

/**
 * Assembles the graph: one node per card, plus the human gate.
 *
 * Every collaborator is passed in — the team, the starting state — so a test
 * builds precisely the workflow the CLI builds.
 */
final readonly class EtlWorkflowFactory
{
    public function __construct(private EtlTeam $team)
    {
    }

    public function create(WorkflowState $state): EtlWorkflow
    {
        return new EtlWorkflow($this->nodes(), $state);
    }

    /**
     * @return list<NodeInterface>
     */
    public function nodes(): array
    {
        $auditTask = EtlTasks::validationAndLoad();

        return [
            new ExtractInvoiceNode(new CardWorker(EtlTasks::pdfExtraction(), $this->team->extractionAlpha())),
            new ExtractPricingNode(new CardWorker(EtlTasks::xlsExtraction(), $this->team->extractionBeta())),
            new TransformNode(new CardWorker(EtlTasks::transformation(), $this->team->transformDelta())),
            new AuditNode(new CardWorker($auditTask, $this->team->qaGamma())),
            new HumanValidationNode($auditTask),
        ];
    }
}
