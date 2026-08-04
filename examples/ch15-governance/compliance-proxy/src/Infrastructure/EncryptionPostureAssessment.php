<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EnforcementAction;

/**
 * The findings of the startup encryption check: `errors` stop the proxy from
 * serving, `warnings` are printed and the proxy continues.
 *
 * Which of the two a finding becomes is the policy file's decision
 * (`action: block` or `action: notify`), not this class's — the same code path
 * serves a laptop and a regulated cluster.
 */
final class EncryptionPostureAssessment
{
    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    public function add(EnforcementAction $action, string $message): void
    {
        if ($action === EnforcementAction::Block) {
            $this->errors[] = $message;

            return;
        }

        $this->warnings[] = $message;
    }

    public function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function isCompliant(): bool
    {
        return $this->errors === [];
    }
}
