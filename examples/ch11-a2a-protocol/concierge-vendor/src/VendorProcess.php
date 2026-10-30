<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\Exception\StreamFailedException;

/**
 * Boots `bin/vendor.php` under PHP's built-in web server and waits until the
 * Agent Card answers.
 *
 * A real process is not optional here: the SDK's `SSEStreamer` returns early
 * under the CLI SAPI, so `message/stream` produces no bytes at all in-process.
 * Both the one-command demo (`bin/main.php`) and the process-boundary test tier
 * need exactly this, so it lives in `src/` rather than being written twice.
 *
 * Two details that are easy to get wrong:
 *  - `-d output_buffering=0`, or PHP holds the SSE frames until the response
 *    ends and the stream stops being a stream;
 *  - port 0 is asked of the OS, not hard-coded, and readiness is decided by
 *    polling the Card — never by sleeping.
 */
final class VendorProcess
{
    private const float POLL_INTERVAL_SECONDS = 0.02;
    private const string HOST = '127.0.0.1';

    /** @var resource */
    private $process;

    /** @param resource $process */
    private function __construct($process, public readonly int $port)
    {
        $this->process = $process;
    }

    /**
     * @param array<string, string> $environment variables set for the child on
     *        top of the inherited environment (tests blank the provider keys)
     */
    public static function start(string $bearerToken, float $timeoutSeconds = 10.0, array $environment = []): self
    {
        $port = self::reserveFreePort();
        $server = new self(self::spawn($port, $bearerToken, $environment), $port);

        if (!self::awaitCard($server->agentCardUrl(), $timeoutSeconds)) {
            $server->stop();

            throw new StreamFailedException(
                sprintf('Vendor on port %d did not become ready within %.1fs', $port, $timeoutSeconds),
            );
        }

        return $server;
    }

    public function baseUrl(): string
    {
        return 'http://' . self::HOST . ':' . $this->port;
    }

    public function agentCardUrl(): string
    {
        return $this->baseUrl() . '/.well-known/agent-card.json';
    }

    public function stop(): void
    {
        if (!is_resource($this->process)) {
            return;
        }

        proc_terminate($this->process);
        proc_close($this->process);
    }

    /**
     * `-d output_buffering=0` is the load-bearing flag: with a buffer in front
     * of it, PHP holds every SSE frame until the response ends.
     *
     * @param array<string, string> $environment
     * @return resource
     */
    private static function spawn(int $port, string $bearerToken, array $environment)
    {
        $router = dirname(__DIR__) . '/bin/vendor.php';
        $pipes = [];

        $process = proc_open(
            [PHP_BINARY, '-S', self::HOST . ':' . $port, '-d', 'output_buffering=0', $router],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            dirname($router),
            ['VENDOR_BEARER_TOKEN' => $bearerToken] + $environment + self::inheritedEnvironment(),
        );

        if (!is_resource($process)) {
            throw new StreamFailedException('Could not start php -S on port ' . $port);
        }

        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        return $process;
    }

    /**
     * Polls the public Agent Card — the same URL a real client discovers — so
     * "ready" means "the whole route is serving", not "the port is open".
     */
    private static function awaitCard(string $url, float $timeoutSeconds): bool
    {
        $context = stream_context_create(['http' => ['timeout' => 0.5, 'ignore_errors' => true]]);
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $body = @file_get_contents($url, false, $context);
            if (is_string($body) && str_contains($body, VendorCard::SKILL_ID)) {
                return true;
            }
            usleep((int) (self::POLL_INTERVAL_SECONDS * 1_000_000));
        }

        return false;
    }

    /** Ask the OS for a port, then hand it straight to `php -S`. */
    private static function reserveFreePort(): int
    {
        $socket = stream_socket_server('tcp://' . self::HOST . ':0', $errno, $errstr);
        if ($socket === false) {
            throw new StreamFailedException("Could not reserve a port: {$errstr} ({$errno})");
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /**
     * The child inherits this process's environment, so an OPENROUTER_API_KEY
     * exported for a live run reaches the Vendor.
     *
     * @return array<string, string>
     */
    private static function inheritedEnvironment(): array
    {
        return getenv();
    }
}
