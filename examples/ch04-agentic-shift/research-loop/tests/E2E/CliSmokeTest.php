<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\E2E;

use AgenticAi\Ch04\ResearchLoop\Anthropic\OfflineClient;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';

/**
 * The process boundary: `php bin/main.php` with every provider key actively
 * unset must exit 0 and print a complete ReAct trace. This is the keyless-green
 * invariant proved at the CLI, not just in-process.
 */
final class CliSmokeTest extends TestCase
{
    private TempDir $temp;

    private string $dir;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
        $this->dir = $this->temp->make(static::class . $this->name());
    }

    protected function tearDown(): void
    {
        $this->temp->remove($this->dir);
    }

    public function testItExitsZeroAndAnswersWithNoApiKeySet(): void
    {
        [$status, $output] = $this->runCli('THREAD_ID=cli-smoke');

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('mode: offline', $output);
        self::assertStringContainsString('THOUGHT', $output);
        self::assertStringContainsString('OBSERVE', $output);
        self::assertStringContainsString(OfflineClient::ANSWER, $output);
    }

    public function testItWritesAResumableCheckpointForTheGivenThreadId(): void
    {
        [$status] = $this->runCli('THREAD_ID=cli-resume');
        self::assertSame(0, $status);

        $path = $this->dir . DIRECTORY_SEPARATOR . 'cli-resume.json';
        self::assertFileExists($path);

        // A second run on the same thread replays the finished session.
        [$secondStatus, $secondOutput] = $this->runCli('THREAD_ID=cli-resume');

        self::assertSame(0, $secondStatus, $secondOutput);
        self::assertStringContainsString('CACHED', $secondOutput);
    }

    /** @return array{int, string} */
    private function runCli(string $threadEnv): array
    {
        $script = escapeshellarg(dirname(__DIR__, 2) . '/bin/main.php');
        $command = sprintf(
            'env -u ANTHROPIC_API_KEY -u MODEL -u ANTHROPIC_MODEL CHECKPOINT_DIR=%s %s %s %s 2>&1',
            escapeshellarg($this->dir),
            escapeshellarg($threadEnv),
            escapeshellarg(PHP_BINARY),
            $script,
        );

        $output = [];
        $status = 0;
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }
}
