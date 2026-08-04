<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditInput;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditLogger;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditRecord;
use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Domain\HashChain;
use DateTimeInterface;
use Psr\Clock\ClockInterface;
use Random\RandomException;

/**
 * Append-only JSONL audit log with a SHA-256 hash chain.
 *
 * Every record's `previousHash` is the previous record's `entryHash`, so
 * deleting or editing any line breaks the chain from that point on and the
 * tampering is detectable with nothing but the file. This is EU AI Act Art. 12
 * record-keeping at its smallest.
 *
 * Two things are injected rather than reached for: the file path (tests point it
 * at a temp directory, never the repo tree) and the wall clock (tests freeze it,
 * so `timestamp` is asserted exactly).
 */
final class FileAuditLogger implements AuditLogger
{
    /** Owner-only. An audit log a second account can read is not evidence. */
    private const int FILE_MODE = 0o600;

    private string $previousHash;

    public function __construct(
        private readonly string $filePath,
        private readonly ClockInterface $clock,
    ) {
        $this->previousHash = $this->recoverChainHead();
    }

    public function log(AuditInput $input, string $requestBody): AuditRecord
    {
        $record = new AuditRecord(
            self::uuidV4(),
            self::isoMillis($this->clock->now()),
            $input,
            new HashChain(self::sha256($requestBody), $this->previousHash),
        );

        $sealed = $record->sealedWith(self::sha256(Json::encode($record->toArray())));
        $this->previousHash = $sealed->chain->entryHash;
        $this->append(Json::encode($sealed->toArray()) . "\n");

        return $sealed;
    }

    /**
     * A file created under the default umask would be world-readable for the
     * instant before a `chmod` could fix it, and "briefly world-readable" is not
     * a property an audit log may have. Narrowing the umask across the write is
     * the only way PHP offers to get the mode right at creation time — the
     * Python port reaches for `os.open(..., 0o600)` for the same reason.
     */
    private function append(string $line): void
    {
        $previousUmask = umask(0o777 & ~self::FILE_MODE);

        try {
            file_put_contents($this->filePath, $line, FILE_APPEND | LOCK_EX);
        } finally {
            umask($previousUmask);
        }
    }

    /** Resume the chain after a restart, or start a fresh one. */
    private function recoverChainHead(): string
    {
        if (!is_file($this->filePath)) {
            return HashChain::GENESIS;
        }

        $content = trim((string) file_get_contents($this->filePath));
        if ($content === '') {
            return HashChain::GENESIS;
        }

        $lines = explode("\n", $content);

        try {
            return Json::decodeObject($lines[count($lines) - 1])->string('entryHash');
        } catch (MalformedDataException) {
            // A truncated final line (a crash mid-append) must not stop the
            // proxy: start a new chain rather than refusing to serve traffic.
            return HashChain::GENESIS;
        }
    }

    /** `2026-01-01T00:00:00.000Z` — the format JavaScript's `toISOString` emits. */
    private static function isoMillis(DateTimeInterface $moment): string
    {
        return $moment->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function sha256(string $data): string
    {
        return hash('sha256', $data);
    }

    /**
     * RFC 4122 v4, matching the `uuid` package the TypeScript original uses.
     *
     * This is the one deliberately non-deterministic value in the example. It
     * never appears in an assertion — the tests assert the *chain*, which is a
     * function of the record's content, not of its id.
     *
     * @throws RandomException when the platform has no source of randomness
     */
    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
