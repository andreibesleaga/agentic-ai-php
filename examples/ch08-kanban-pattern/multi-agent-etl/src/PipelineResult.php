<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;

use function trim;

/**
 * What `EtlPipeline::run()` hands back — KaibanJS' `output.result` plus the board
 * it came from.
 */
final readonly class PipelineResult
{
    public function __construct(
        public Board $board,
        public ?string $error = null,
    ) {
    }

    public function status(): WorkflowStatus
    {
        return $this->board->workflowStatus;
    }

    /** The final database payload: the result of the LAST card on the board. */
    public function payload(): string
    {
        return $this->board->payload();
    }

    /**
     * Fail loudly. An empty payload means the pipeline did not actually produce
     * data, and a board that never reached FINISHED did not finish. Either one is
     * a non-zero exit so CI and shell callers can detect it, instead of the
     * process silently exiting 0 on a null result.
     */
    public function exitCode(): int
    {
        if ($this->status() !== WorkflowStatus::FINISHED) {
            return 1;
        }

        return trim($this->payload()) === '' ? 1 : 0;
    }
}
