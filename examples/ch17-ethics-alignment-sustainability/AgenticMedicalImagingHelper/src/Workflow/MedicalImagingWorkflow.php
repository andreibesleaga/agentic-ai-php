<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Workflow;

use NeuronAI\Workflow\NodeInterface;
use NeuronAI\Workflow\Persistence\InMemoryPersistence;
use NeuronAI\Workflow\Workflow;
use NeuronAI\Workflow\WorkflowState;

/**
 * The medical-imaging graph as a NeuronAI workflow.
 *
 * The workflow id is fixed rather than NeuronAI's default `uniqid('workflow_')`:
 * nothing in this example resumes, and a deterministic id keeps the tests (and
 * this file's behaviour) free of the wall clock.
 *
 * Persistence is in-memory because the whole run happens in one process. This
 * pipeline has no human-in-the-loop interrupt — Chapter 8's example is where
 * that lesson lives — so persistence is only here because the base class wants
 * somewhere to put one.
 */
final class MedicalImagingWorkflow extends Workflow
{
    public const string WORKFLOW_ID = 'ch17-medical-imaging';

    /** @param list<NodeInterface> $nodes in graph order */
    public function __construct(array $nodes, WorkflowState $state)
    {
        parent::__construct(
            persistence: new InMemoryPersistence(),
            resumeToken: self::WORKFLOW_ID,
            state: $state,
        );

        $this->addNodes($nodes);
    }
}
