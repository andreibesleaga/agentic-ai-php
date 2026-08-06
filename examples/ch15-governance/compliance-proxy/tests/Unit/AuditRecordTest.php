<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditInput;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditOutcome;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditRecord;
use AgenticAi\Ch15\ComplianceProxy\Domain\HashChain;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The on-disk audit shape is a cross-language contract.
 *
 * The TypeScript writer builds one object literal and calls `JSON.stringify`,
 * so the key *order* is the literal's order and `undefined` optionals vanish.
 * Both are asserted exactly here: the entry hash is computed over that
 * serialisation, so a reordered key would make a log written by one
 * implementation read as tampered by another.
 */
final class AuditRecordTest extends TestCase
{
    #[Test]
    public function a_forwarded_record_serialises_in_the_typescript_key_order(): void
    {
        $record = self::record(AuditOutcome::forwarded());

        self::assertSame(
            [
                'id',
                'timestamp',
                'agentId',
                'action',
                'model',
                'policyViolations',
                'requestHash',
                'previousHash',
                'entryHash',
            ],
            array_keys($record->toArray()),
        );
    }

    #[Test]
    public function it_omits_reason_and_token_count_rather_than_writing_them_as_null(): void
    {
        $record = self::record(AuditOutcome::forwarded());

        self::assertArrayNotHasKey('reason', $record->toArray());
        self::assertArrayNotHasKey('tokenCount', $record->toArray());
    }

    #[Test]
    public function a_blocked_record_carries_reason_and_token_count_in_their_declared_places(): void
    {
        $record = self::record(
            AuditOutcome::blocked('PII detected: [email]', [new PolicyViolation('PII detected: [email]')]),
            tokenCount: 256,
        );

        self::assertSame(
            [
                'id',
                'timestamp',
                'agentId',
                'action',
                'reason',
                'model',
                'tokenCount',
                'policyViolations',
                'requestHash',
                'previousHash',
                'entryHash',
            ],
            array_keys($record->toArray()),
        );
    }

    #[Test]
    public function it_renders_violations_as_the_plain_message_strings_the_typescript_log_holds(): void
    {
        $record = self::record(AuditOutcome::blocked('two problems', [
            new PolicyViolation('Model "gpt-4-turbo" not allowed for role. Allowed: [gpt-4o]'),
            new PolicyViolation('PII detected: [email]'),
        ]));

        self::assertSame(
            [
                'Model "gpt-4-turbo" not allowed for role. Allowed: [gpt-4o]',
                'PII detected: [email]',
            ],
            $record->toArray()['policyViolations'],
        );
    }

    #[Test]
    public function the_record_written_for_a_forwarded_request_names_the_forwarded_action(): void
    {
        $record = self::record(AuditOutcome::forwarded());

        self::assertSame('forwarded', $record->toArray()['action']);
        self::assertSame(AuditAction::Forwarded, $record->input->outcome->action);
        self::assertNull($record->input->outcome->reason);
        self::assertSame([], $record->input->outcome->violations);
    }

    #[Test]
    public function the_record_written_for_a_blocked_request_names_the_blocked_action(): void
    {
        $record = self::record(AuditOutcome::blocked('nope', []));

        self::assertSame('blocked', $record->toArray()['action']);
        self::assertSame(AuditAction::Blocked, $record->input->outcome->action);
    }

    #[Test]
    public function sealing_returns_a_copy_and_leaves_the_unsealed_record_untouched(): void
    {
        $record = self::record(AuditOutcome::forwarded());
        $sealed = $record->sealedWith('deadbeef');

        self::assertSame('', $record->chain->entryHash);
        self::assertSame('deadbeef', $sealed->chain->entryHash);
        self::assertSame($record->id, $sealed->id);
        self::assertSame($record->timestamp, $sealed->timestamp);
        self::assertSame($record->chain->requestHash, $sealed->chain->requestHash);
        self::assertSame($record->chain->previousHash, $sealed->chain->previousHash);
    }

    #[Test]
    public function the_entry_hash_is_blank_in_the_serialisation_that_is_hashed(): void
    {
        // The TypeScript original hashes `{ ...entry, entryHash: "" }`. The key
        // must therefore be *present and empty*, not absent.
        $record = self::record(AuditOutcome::forwarded());

        self::assertSame('', $record->toArray()['entryHash']);
    }

    #[Test]
    public function a_fresh_chain_starts_from_sixty_four_zeroes(): void
    {
        self::assertSame(str_repeat('0', 64), HashChain::GENESIS);
    }

    private static function record(AuditOutcome $outcome, ?int $tokenCount = null): AuditRecord
    {
        return new AuditRecord(
            'test-id',
            '2026-01-01T00:00:00.000Z',
            new AuditInput('agent-001', 'gpt-4o', $outcome, $tokenCount),
            new HashChain('request-hash', HashChain::GENESIS),
        );
    }
}
