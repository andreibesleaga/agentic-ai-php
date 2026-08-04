<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * One entry in the append-only audit log — the EU AI Act Art. 12 record-keeping
 * requirement at its smallest.
 *
 * {@see toArray()} defines the on-disk shape, and the shape is a contract:
 * TypeScript key names, TypeScript key *order*, and absent (rather than null)
 * optional fields, because `JSON.stringify` omits `undefined`. The hash chain is
 * computed over that serialisation, so reordering a key would silently
 * invalidate every log written by another implementation.
 */
final readonly class AuditRecord
{
    public function __construct(
        public string $id,
        public string $timestamp,
        public AuditInput $input,
        public HashChain $chain,
    ) {
    }

    public function sealedWith(string $entryHash): self
    {
        return new self($this->id, $this->timestamp, $this->input, $this->chain->sealedWith($entryHash));
    }

    /**
     * The on-disk record. Key order is load-bearing — do not reorder.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $record = [
            'id' => $this->id,
            'timestamp' => $this->timestamp,
            'agentId' => $this->input->agentId,
            'action' => $this->input->outcome->action->value,
        ];

        if ($this->input->outcome->reason !== null) {
            $record['reason'] = $this->input->outcome->reason;
        }

        $record['model'] = $this->input->model;

        if ($this->input->tokenCount !== null) {
            $record['tokenCount'] = $this->input->tokenCount;
        }

        $record['policyViolations'] = PolicyViolation::messages($this->input->outcome->violations);
        $record['requestHash'] = $this->chain->requestHash;
        $record['previousHash'] = $this->chain->previousHash;
        $record['entryHash'] = $this->chain->entryHash;

        return $record;
    }
}
