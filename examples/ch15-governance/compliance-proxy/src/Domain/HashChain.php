<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * The tamper-evidence of one audit record.
 *
 * `requestHash` pins the exact bytes that were judged, `previousHash` links to
 * the record before it, and `entryHash` seals both. Editing or deleting any
 * line breaks every link after it, so tampering is detectable with nothing more
 * than the file — no database, no signing service.
 */
final readonly class HashChain
{
    /** The `previousHash` of the very first record in a fresh log. */
    public const string GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        public string $requestHash,
        public string $previousHash,
        public string $entryHash = '',
    ) {
    }

    /** The sealed copy — the hash is computed over the record with this field blank. */
    public function sealedWith(string $entryHash): self
    {
        return new self($this->requestHash, $this->previousHash, $entryHash);
    }
}
