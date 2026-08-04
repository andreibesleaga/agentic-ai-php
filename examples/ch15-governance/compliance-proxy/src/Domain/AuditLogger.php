<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/** Port for the append-only, tamper-evident record of every decision. */
interface AuditLogger
{
    /**
     * Append one record and return it, sealed.
     *
     * `$requestBody` is the exact text that was judged and, if allowed, the
     * exact text forwarded upstream — hashing it is what lets the record prove
     * *which* request it describes.
     */
    public function log(AuditInput $input, string $requestBody): AuditRecord;
}
