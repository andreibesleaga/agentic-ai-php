<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\E2E;

use AgenticAi\Ch02\AgentConsole\OllamaProbe;
use PHPUnit\Framework\TestCase;

/**
 * The process boundary: `bin/main.php` run as a real command with every API key
 * actively unset, plus the probe's happy path against a throwaway local server
 * standing in for an Ollama daemon.
 *
 * The server binds an ephemeral port and the test polls until it accepts a
 * connection — no `sleep()` anywhere, so this neither flakes on a slow box nor
 * wastes time on a fast one.
 */
final class AgentConsoleTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    /** @return array{0:int,1:string} exit code and stdout */
    private function runConsole(): array
    {
        $command = sprintf(
            'OPENAI_API_KEY= OPENROUTER_API_KEY= %s %s 2>/dev/null',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::ENTRY_POINT),
        );

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [$exitCode, implode("\n", $output)];
    }

    public function testTheConsoleExitsZeroWithNoApiKeysSet(): void
    {
        [$exitCode, $stdout] = $this->runConsole();

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Chapter 2 Practitioner Environment', $stdout);
    }

    public function testTheConsoleReportsMissingSecretsWithoutFailing(): void
    {
        [$exitCode, $stdout] = $this->runConsole();

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('OPENAI_API_KEY', $stdout);
        self::assertStringContainsString('MISSING', $stdout);
    }

    public function testTheConsoleAlwaysPrintsEveryCheckAndTheNextSteps(): void
    {
        [, $stdout] = $this->runConsole();

        foreach (['php-version', 'composer', 'php-extensions', 'ollama-connectivity'] as $name) {
            self::assertStringContainsString($name, $stdout);
        }
        self::assertStringContainsString('Next steps:', $stdout);
    }

    public function testTheProbeReportsOkAgainstAServerThatAnswersApiTags(): void
    {
        $docroot = $this->fakeOllamaDocroot();
        $port = $this->freePort();
        $server = $this->startServer($port, $docroot);

        try {
            $this->awaitPort($port);
            self::assertTrue((new OllamaProbe(2.0))->isReachable("http://127.0.0.1:{$port}"));
        } finally {
            proc_terminate($server);
            proc_close($server);
            unlink($docroot . '/api/tags');
            rmdir($docroot . '/api');
            rmdir($docroot);
        }
    }

    /** @return resource the running server process */
    private function startServer(int $port, string $docroot)
    {
        // Array form on purpose: given a string, proc_open wraps the command in
        // `/bin/sh -c`, and proc_terminate() would then kill the shell and leave
        // the server orphaned, holding the suite's stdout open forever.
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $docroot],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ],
            $pipes,
        );
        self::assertIsResource($server);
        // All three descriptors are files, so proc_open opens no pipes at all —
        // which is exactly why nothing here can deadlock on an unread buffer.
        self::assertSame([], $pipes);

        return $server;
    }

    /** A doc root whose only file is `api/tags` — exactly what the probe asks for. */
    private function fakeOllamaDocroot(): string
    {
        $docroot = sys_get_temp_dir() . '/ch02-ollama-' . bin2hex(random_bytes(6));
        mkdir($docroot . '/api', 0o777, true);
        file_put_contents($docroot . '/api/tags', '{"models":[]}');

        return $docroot;
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $name = stream_socket_get_name($socket, false);
        self::assertIsString($name);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /** Poll (never sleep-and-hope) until the port accepts; fail loudly if it never does. */
    private function awaitPort(int $port, int $attempts = 200): void
    {
        $errno = 0;
        $errstr = '';
        for ($i = 0; $i < $attempts; $i++) {
            $client = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if (is_resource($client)) {
                fclose($client);

                return;
            }
            usleep(25_000);
        }

        self::fail("the stand-in Ollama server never accepted on port {$port}: {$errstr} ({$errno})");
    }
}
