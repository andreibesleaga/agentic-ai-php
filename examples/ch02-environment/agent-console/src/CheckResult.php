<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * One line of the report: what was checked, how it went, and a human-readable
 * detail. `detail` is the only free-text field and it is never allowed to carry
 * a secret — see {@see EnvironmentChecker::checkSecretVar()}.
 */
final readonly class CheckResult
{
    public function __construct(
        public string $name,
        public Status $status,
        public string $detail,
    ) {
    }
}
