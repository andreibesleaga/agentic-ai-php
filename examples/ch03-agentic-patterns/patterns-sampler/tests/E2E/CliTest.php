<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch03\PatternsSampler\E2E;

use PHPUnit\Framework\TestCase;

/**
 * The process boundary, keyless and with a key whose calls fail.
 *
 * The failing run sets a dummy OPENROUTER_API_KEY and points HTTPS_PROXY at a
 * closed local port, so every live call fails fast without leaving the
 * machine. The demo must still exit 0 and print the offline output.
 */
final class CliTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    private const string DEAD_PROXY = 'http://127.0.0.1:9';

    /** @var array<string, array{code:int, stdout:string, stderr:string}> */
    private static array $runs = [];

    /**
     * @param array<string, string> $env
     * @return array{code:int, stdout:string, stderr:string}
     */
    private static function runCli(string $name, array $env): array
    {
        if (isset(self::$runs[$name])) {
            return self::$runs[$name];
        }

        $base = ['OPENROUTER_API_KEY' => '', 'OPENAI_API_KEY' => '', 'ANTHROPIC_API_KEY' => ''];
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, self::ENTRY_POINT],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), $base, $env),
        );
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return self::$runs[$name] = ['code' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /** @return array{code:int, stdout:string, stderr:string} */
    private static function keyless(): array
    {
        return self::runCli('keyless', []);
    }

    /** @return array{code:int, stdout:string, stderr:string} */
    private static function failingKey(): array
    {
        return self::runCli('failing-key', [
            'OPENROUTER_API_KEY' => 'not-a-real-key',
            'HTTPS_PROXY' => self::DEAD_PROXY,
            'https_proxy' => self::DEAD_PROXY,
            'NO_PROXY' => '',
            'no_proxy' => '',
        ]);
    }

    /**
     * Drops the per-demo mode line and the measured latencies (demo 07), the
     * places the two runs differ by design.
     */
    private static function normalize(string $stdout): string
    {
        return (string) preg_replace(
            ['/^\(mode: .*\)$/m', '/"latencyMs":[0-9.]+/', '/ \| [0-9.]+ \| (\d+)$/m'],
            ['(mode)', '"latencyMs":_', ' | _ | $1'],
            $stdout,
        );
    }

    public function testItExitsZeroWithNoApiKey(): void
    {
        self::assertSame(0, self::keyless()['code']);
    }

    public function testAKeyWhoseCallsFailStillExitsZero(): void
    {
        self::assertSame(0, self::failingKey()['code']);
    }

    public function testAFailedLiveCallSaysSoOnStderr(): void
    {
        self::assertStringContainsString('; continuing offline', self::failingKey()['stderr']);
    }

    public function testAFailedLiveCallPrintsTheOfflineOutput(): void
    {
        self::assertSame(
            self::normalize(self::keyless()['stdout']),
            self::normalize(self::failingKey()['stdout']),
        );
    }
}
