<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditInput;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditLogger;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditRecord;
use AgenticAi\Ch15\ComplianceProxy\Domain\HashChain;

/**
 * Keeps what it was asked to log instead of writing a file.
 *
 * The pipeline suite asserts the *content* of the record — which is state the
 * caller can inspect — rather than "the logger was called", which would pass
 * even if the record were wrong.
 */
final class RecordingAuditLogger implements AuditLogger
{
    /** @var list<array{input: AuditInput, body: string}> */
    public array $entries = [];

    public function log(AuditInput $input, string $requestBody): AuditRecord
    {
        $this->entries[] = ['input' => $input, 'body' => $requestBody];

        return new AuditRecord(
            'test-id',
            '2026-01-01T00:00:00.000Z',
            $input,
            new HashChain('abc', HashChain::GENESIS, 'def'),
        );
    }

    public function lastInput(): AuditInput
    {
        return $this->entries[count($this->entries) - 1]['input'];
    }
}
