<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * Raised when a caller resumes or updates an audit thread that was never
 * checkpointed. It fails loudly rather than silently starting a fresh audit,
 * because resuming a thread that does not exist would mean the approval gate
 * was bypassed — the one thing this example exists to prevent.
 *
 * The only exception type this example declares, so it extends the SPL class
 * that describes it and nothing else. A marker interface or an abstract base
 * with a single subclass would be ceremony, not typing.
 */
final class UnknownThreadException extends \RuntimeException
{
    public function __construct(string $threadId)
    {
        parent::__construct(sprintf('No checkpoint saved for thread "%s".', $threadId));
    }
}
