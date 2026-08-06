<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Support;

/**
 * Boots `src/server.php` under PHP's built-in web server and waits until it
 * answers MCP.
 *
 * Three details that are easy to get wrong, all of them load-bearing:
 *
 *  - the port is asked of the **OS** (`:0`), never hard-coded, so two suites can
 *    run at once and a developer's own server on 8080 is irrelevant;
 *  - readiness is decided by **polling the endpoint**, never by sleeping — and
 *    the poll gives up early if the child has already died, so a broken server
 *    fails fast instead of after a timeout;
 *  - `-d output_buffering=0`, because a Streamable-HTTP response may become an
 *    SSE stream and a buffer in front of it stops the stream being one.
 *
 * The database and the session directory are per-instance temp dirs, so the
 * suite never writes into the repository tree and never inherits another run's
 * rows.
 */
final class McpServerProcess
{
    private const string HOST = '127.0.0.1';

    private const float POLL_INTERVAL_SECONDS = 0.02;

    /** @var resource */
    private $process;

    /** @param resource $process */
    private function __construct($process, public readonly int $port, public readonly string $databaseDirectory)
    {
        $this->process = $process;
    }

    public static function start(float $timeoutSeconds = 20.0): self
    {
        $port = self::reserveFreePort();
        $databaseDirectory = self::temporaryDirectory('mcp-db-');
        $server = new self(
            self::spawn($port, $databaseDirectory, self::temporaryDirectory('mcp-sessions-')),
            $port,
            $databaseDirectory,
        );

        if (!$server->awaitReady($timeoutSeconds)) {
            $server->stop();

            throw new \RuntimeException("MCP server on port {$port} did not become ready.");
        }

        return $server;
    }

    public function endpoint(): string
    {
        return 'http://' . self::HOST . ':' . $this->port . '/mcp';
    }

    public function stop(): void
    {
        if (!is_resource($this->process)) {
            return;
        }

        proc_terminate($this->process);
        proc_close($this->process);
    }

    /** Ask the OS for a port, then hand the number straight to `php -S`. */
    public static function reserveFreePort(): int
    {
        $socket = stream_socket_server('tcp://' . self::HOST . ':0', $errno, $errstr);
        if ($socket === false) {
            throw new \RuntimeException("Could not reserve a port: {$errstr} ({$errno})");
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    public static function unreachableEndpoint(): string
    {
        return 'http://' . self::HOST . ':' . self::reserveFreePort() . '/mcp';
    }

    /** @return resource */
    private static function spawn(int $port, string $databaseDirectory, string $sessionDirectory)
    {
        $pipes = [];
        $process = proc_open(
            [
                \PHP_BINARY,
                '-S',
                self::HOST . ':' . $port,
                '-d',
                'output_buffering=0',
                dirname(__DIR__, 2) . '/src/server.php',
            ],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['MCP_DB_DIR' => $databaseDirectory, 'MCP_SESSION_DIR' => $sessionDirectory] + self::inheritedEnvironment(),
        );

        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start php -S on port ' . $port);
        }

        return $process;
    }

    /**
     * "Ready" means the whole MCP route answers, not merely that the port is
     * open: a bare TCP accept happens before `php -S` has compiled the script.
     */
    public function awaitReady(float $timeoutSeconds): bool
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            if (!$this->isRunning()) {
                return false;
            }
            if (str_contains($this->probe(), '"jsonrpc"')) {
                return true;
            }
            usleep((int) (self::POLL_INTERVAL_SECONDS * 1_000_000));
        }

        return false;
    }

    /** An `initialize` with no id: any JSON-RPC answer proves the stack is up. */
    private function probe(): string
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json, text/event-stream\r\n",
            'content' => '{"jsonrpc":"2.0"}',
            'timeout' => 1.0,
            'ignore_errors' => true,
        ]]);

        return (string) @file_get_contents($this->endpoint(), false, $context);
    }

    private function isRunning(): bool
    {
        $status = proc_get_status($this->process);

        return $status['running'];
    }

    private static function temporaryDirectory(string $prefix): string
    {
        $path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
        mkdir($path, 0o700, true);

        return $path;
    }

    /** @return array<string, string> */
    private static function inheritedEnvironment(): array
    {
        /** @var array<string, string> $environment */
        $environment = getenv();

        return $environment;
    }
}
