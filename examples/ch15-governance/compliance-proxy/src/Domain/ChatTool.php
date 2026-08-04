<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * A tool the agent is asking the model to be allowed to call.
 *
 * Only the name matters to the policy engine — the JSON schema of the tool is
 * forwarded untouched. Restricting this list is how Chapter 15 prevents
 * excessive agency (OWASP LLM06).
 */
final readonly class ChatTool
{
    public function __construct(
        public string $type,
        public string $functionName,
    ) {
    }
}
