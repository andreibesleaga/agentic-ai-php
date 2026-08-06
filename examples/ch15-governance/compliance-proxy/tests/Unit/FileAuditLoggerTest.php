<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditInput;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditOutcome;
use AgenticAi\Ch15\ComplianceProxy\Domain\HashChain;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\FrozenClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Clock\SystemClock;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\FileAuditLogger;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Json;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\TempFiles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/file-audit-logger.test.ts`, plus the tamper check an
 * auditor would actually run.
 *
 * Every logger here writes under the system temp directory — nothing in this
 * suite may leave a file in the repository tree — and the clock is frozen, so
 * `timestamp`, and therefore the hash chain, is asserted exactly.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") the on-disk contract has many
 * independent properties, and each deserves to fail on its own.
 */
final class FileAuditLoggerTest extends TestCase
{
    private string $directory;

    private string $logPath;

    protected function setUp(): void
    {
        $this->directory = TempFiles::directory();
        $this->logPath = $this->directory . '/audit.jsonl';
    }

    protected function tearDown(): void
    {
        TempFiles::remove($this->directory);
    }

    #[Test]
    public function it_seals_a_record_with_every_field_the_typescript_entry_has(): void
    {
        $record = $this->logger()->log(self::forwarded('agent-001'), '{"model":"gpt-4o"}');

        self::assertNotSame('', $record->id);
        self::assertSame('2026-01-01T00:00:00.000Z', $record->timestamp);
        self::assertSame('agent-001', $record->input->agentId);
        self::assertSame('forwarded', $record->input->outcome->action->value);
        self::assertNotSame('', $record->chain->requestHash);
        self::assertNotSame('', $record->chain->entryHash);
        self::assertSame(HashChain::GENESIS, $record->chain->previousHash);
    }

    #[Test]
    public function it_writes_one_json_line_per_record(): void
    {
        $this->logger()->log(self::forwarded('a1'), 'body1');

        self::assertSame('a1', $this->entries()[0]['agentId']);
    }

    #[Test]
    public function it_creates_the_audit_file_owner_readable_only(): void
    {
        // An audit log a second account can read is not evidence — and the file
        // must never be world-readable even for the instant before a chmod.
        $this->logger()->log(self::forwarded('a1'), 'body1');

        self::assertSame(0o600, fileperms($this->logPath) & 0o777);
    }

    #[Test]
    public function the_second_record_links_back_to_the_first(): void
    {
        $logger = $this->logger();
        $first = $logger->log(self::forwarded('a1'), 'body1');
        $second = $logger->log(self::blocked('a2', 'PII'), 'body2');

        self::assertSame($first->chain->entryHash, $second->chain->previousHash);
    }

    #[Test]
    public function it_resumes_the_chain_after_a_restart(): void
    {
        $first = $this->logger()->log(self::forwarded('a1'), 'body');

        // A second instance over the same path is what a restart looks like.
        $next = $this->logger()->log(self::forwarded('a2'), 'body2');

        self::assertSame($first->chain->entryHash, $next->chain->previousHash);
    }

    #[Test]
    public function it_starts_from_genesis_when_the_file_does_not_exist_yet(): void
    {
        $logger = new FileAuditLogger($this->directory . '/new.jsonl', new FrozenClock());

        self::assertSame(HashChain::GENESIS, $logger->log(self::forwarded('a1'), 'body')->chain->previousHash);
    }

    #[Test]
    public function it_starts_from_genesis_when_the_file_exists_but_is_empty(): void
    {
        file_put_contents($this->logPath, "\n");

        self::assertSame(HashChain::GENESIS, $this->logger()->log(self::forwarded('a1'), 'b')->chain->previousHash);
    }

    #[Test]
    public function it_starts_a_fresh_chain_when_the_last_line_is_truncated(): void
    {
        // A crash mid-append must not stop the proxy serving traffic; the broken
        // link stays visible in the file for whoever audits it.
        file_put_contents($this->logPath, "not json at all\n");

        self::assertSame(HashChain::GENESIS, $this->logger()->log(self::forwarded('a1'), 'b')->chain->previousHash);
    }

    #[Test]
    public function a_blocked_record_keeps_its_reason_and_its_violations(): void
    {
        $this->logger()->log(self::blocked('a1', 'PII detected: [email]'), 'body');

        $entry = $this->entries()[0];

        self::assertSame('blocked', $entry['action']);
        self::assertSame('PII detected: [email]', $entry['reason']);
        self::assertSame(['PII detected: [email]'], $entry['policyViolations']);
    }

    #[Test]
    public function the_on_disk_field_names_keep_the_typescript_spelling_and_order(): void
    {
        $this->logger()->log(self::forwarded('a1'), 'body');

        self::assertSame([
            'id',
            'timestamp',
            'agentId',
            'action',
            'model',
            'policyViolations',
            'requestHash',
            'previousHash',
            'entryHash',
        ], array_keys($this->entries()[0]));
    }

    #[Test]
    public function optional_fields_are_omitted_rather_than_written_as_null(): void
    {
        // `JSON.stringify` drops `undefined`; anything else would change the
        // bytes the chain is computed over.
        $this->logger()->log(self::forwarded('a1'), 'body');

        self::assertArrayNotHasKey('reason', $this->entries()[0]);
        self::assertArrayNotHasKey('tokenCount', $this->entries()[0]);
    }

    #[Test]
    public function the_request_hash_pins_the_exact_bytes_that_were_judged(): void
    {
        $this->logger()->log(self::forwarded('a1'), '{"model":"gpt-4o"}');

        self::assertSame(hash('sha256', '{"model":"gpt-4o"}'), $this->entries()[0]['requestHash']);
    }

    #[Test]
    public function every_written_line_verifies_against_a_recomputed_hash(): void
    {
        // The tamper check an auditor would run with nothing but the file.
        $logger = $this->logger();
        $logger->log(self::forwarded('a1'), 'body1');
        $logger->log(self::forwarded('a2'), 'body2');

        $previous = HashChain::GENESIS;
        foreach ($this->entries() as $entry) {
            self::assertSame($previous, $entry['previousHash']);

            $unsigned = $entry;
            $unsigned['entryHash'] = '';
            self::assertSame(hash('sha256', Json::encode($unsigned)), $entry['entryHash']);

            $previous = $entry['entryHash'];
        }
    }

    #[Test]
    public function editing_a_record_breaks_its_own_seal(): void
    {
        $this->logger()->log(self::forwarded('a1'), 'body1');

        $tampered = $this->entries()[0];
        $tampered['agentId'] = 'someone-else';
        $sealed = $tampered['entryHash'];
        $tampered['entryHash'] = '';

        self::assertNotSame($sealed, hash('sha256', Json::encode($tampered)));
    }

    #[Test]
    public function the_ids_it_mints_are_distinct_rfc_4122_v4_uuids(): void
    {
        $logger = $this->logger();
        $first = $logger->log(self::forwarded('a1'), 'body1');
        $second = $logger->log(self::forwarded('a1'), 'body2');

        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $first->id,
        );
        self::assertNotSame($first->id, $second->id);
    }

    #[Test]
    public function the_production_clock_reports_utc(): void
    {
        self::assertSame('UTC', (new SystemClock())->now()->getTimezone()->getName());
    }

    private function logger(): FileAuditLogger
    {
        return new FileAuditLogger($this->logPath, new FrozenClock());
    }

    /** @return list<array<string, mixed>> */
    private function entries(): array
    {
        $content = trim((string) file_get_contents($this->logPath));

        return array_map(
            /** @return array<string, mixed> */
            static function (string $line): array {
                /** @var array<string, mixed> $entry */
                $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

                return $entry;
            },
            explode("\n", $content),
        );
    }

    private static function forwarded(string $agentId): AuditInput
    {
        return new AuditInput($agentId, 'gpt-4o', AuditOutcome::forwarded());
    }

    private static function blocked(string $agentId, string $reason): AuditInput
    {
        return new AuditInput($agentId, 'gpt-4o', AuditOutcome::blocked($reason, [new PolicyViolation($reason)]));
    }
}
