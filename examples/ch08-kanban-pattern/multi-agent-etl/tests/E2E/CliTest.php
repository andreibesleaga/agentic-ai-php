<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\E2E;

use function escapeshellarg;
use function exec;
use function implode;

use const PHP_BINARY;

use PHPUnit\Framework\TestCase;

use function sprintf;

/**
 * The process boundary: `bin/main.php` run as a real command with every provider
 * key actively unset — the keyless-green invariant this repository promises.
 */
final class CliTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    /** @var array{0:int,1:string}|null */
    private static ?array $run = null;

    /** @return array{0:int,1:string} exit code and stdout */
    private function demo(): array
    {
        if (self::$run !== null) {
            return self::$run;
        }

        $command = sprintf(
            'OPENAI_API_KEY= VITE_OPENAI_API_KEY= ANTHROPIC_API_KEY= FIRECRAWL_API_KEY= %s %s 2>/dev/null',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::ENTRY_POINT),
        );

        $lines = [];
        $code = 0;
        exec($command, $lines, $code);

        return self::$run = [$code, implode("\n", $lines)];
    }

    public function testItExitsZeroWithNoApiKeysAtAll(): void
    {
        [$code] = $this->demo();

        self::assertSame(0, $code);
    }

    public function testItAnnouncesTheOfflineModeAndTheHumanHandover(): void
    {
        [, $stdout] = $this->demo();

        self::assertStringContainsString('Starting Extract, Transform, Load (ETL) pipeline... (offline)', $stdout);
        self::assertStringContainsString(
            ' Mandatory Human Intervention required for: Compliance Review and ERP Load Preparation',
            $stdout
        );
    }

    public function testItPrintsTheKanbanBoardWithEveryCardInTheDoneColumn(): void
    {
        [, $stdout] = $this->demo();

        self::assertStringContainsString('Enterprise Document Processing Pipeline [FINISHED]', $stdout);
        self::assertStringContainsString('| TODO                | DOING               | AWAITING_VALIDATION ', $stdout);
        self::assertStringContainsString('PDF Invoice Extr...', $stdout);
    }

    public function testItPrintsTheFinalDatabasePayload(): void
    {
        [, $stdout] = $this->demo();

        self::assertStringContainsString('--- ETL Pipeline Execution Complete ---', $stdout);
        self::assertStringContainsString('Final Database Payload:', $stdout);
        self::assertStringContainsString('"grand_total": 1500.0', $stdout);
        self::assertStringNotContainsString('did NOT produce a payload', $stdout);
    }
}
