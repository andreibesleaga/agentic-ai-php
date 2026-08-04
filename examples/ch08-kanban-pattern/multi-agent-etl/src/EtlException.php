<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl;

use RuntimeException;

/**
 * The one exception type this example throws.
 *
 * Anything NeuronAI throws (`WorkflowException`, `ProviderException`,
 * `WorkflowInterrupt`) keeps its own type — the pipeline catches
 * `WorkflowInterrupt` deliberately, and lets genuine framework faults surface as
 * an ERRORED board rather than disguising them as ours.
 */
final class EtlException extends RuntimeException
{
}
