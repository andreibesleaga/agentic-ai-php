<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Support;

use AgenticAi\Ch08\MultiAgentEtl\EtlPipeline;
use AgenticAi\Ch08\MultiAgentEtl\EtlTeam;
use AgenticAi\Ch08\MultiAgentEtl\Hitl\AutoApprover;
use AgenticAi\Ch08\MultiAgentEtl\Llm\ProviderFactory;
use AgenticAi\Ch08\MultiAgentEtl\Tasks\EtlTasks;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflow;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflowFactory;

require_once __DIR__ . '/RecordingOutput.php';

/**
 * The offline pipeline, wired exactly as `bin/main.php` wires it — one place, so
 * a test never asserts against a differently-assembled board.
 */
final class PipelineHarness
{
    public const string SAMPLES_DIR = __DIR__ . '/../../samples';

    public readonly ProviderFactory $providers;

    public readonly RecordingOutput $output;

    public readonly EtlWorkflowFactory $workflows;

    /**
     * @param array<string, string> $env
     */
    public function __construct(array $env = [])
    {
        $this->providers = ProviderFactory::fromEnvironment($env);
        $this->output = new RecordingOutput();
        $this->workflows = new EtlWorkflowFactory(new EtlTeam($this->providers, self::SAMPLES_DIR));
    }

    public function pipeline(): EtlPipeline
    {
        return new EtlPipeline($this->workflows, new AutoApprover($this->output));
    }

    /** A workflow on a fresh board, for tests that drive run/resume themselves. */
    public function workflow(): EtlWorkflow
    {
        return $this->workflows->create(BoardState::initial(EtlTasks::board()));
    }
}
