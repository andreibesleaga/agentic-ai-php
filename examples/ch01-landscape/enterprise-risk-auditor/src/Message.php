<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * One entry in the audit transcript (stands in for LangChain's `BaseMessage`).
 *
 * Deliberately dumb: two fields, no behaviour. The transcript is an audit
 * trail, so a message must be cheap to create, impossible to mutate and
 * trivial to serialise for {@see VendorRiskState::toArray()}.
 *
 * `role` defaults to {@see Role::Ai} because every message the pipeline writes
 * is the agent speaking — the TypeScript says the same thing by calling
 * `new AIMessage(text)`. Only the CLI's opening line is a human's.
 */
final readonly class Message
{
    public function __construct(
        public string $content,
        public Role $role = Role::Ai,
    ) {
    }
}
