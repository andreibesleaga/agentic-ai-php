<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Integration;

use AgenticAi\Ch02\AgentConsole\OllamaProbe;
use PHPUnit\Framework\TestCase;

/**
 * The real probe, against loopback only — no external network, so this runs on
 * an air-gapped CI box. The port is bound and immediately released, which makes
 * it a port nothing is listening on *by construction* rather than by hoping.
 *
 * The reachable path is covered end-to-end in `tests/E2E/AgentConsoleTest.php`,
 * where a throwaway `php -S` server actually answers `/api/tags`.
 */
final class OllamaProbeTest extends TestCase
{
    private static function closedLoopbackPort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertIsResource($server, "could not bind a loopback port: {$errstr} ({$errno})");
        $name = stream_socket_get_name($server, false);
        self::assertIsString($name);
        fclose($server);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    public function testAPortNothingIsListeningOnIsUnreachable(): void
    {
        $probe = new OllamaProbe(0.5);

        self::assertFalse($probe->isReachable('http://127.0.0.1:' . self::closedLoopbackPort()));
    }

    public function testATrailingSlashOnTheHostIsToleratedAndStillUnreachable(): void
    {
        $probe = new OllamaProbe(0.5);

        self::assertFalse($probe->isReachable('http://127.0.0.1:' . self::closedLoopbackPort() . '/'));
    }

    public function testAnUnusableHostIsReportedAsUnreachableRatherThanThrowing(): void
    {
        $probe = new OllamaProbe(0.5);

        // Not a URL PHP's stream wrappers can open at all: still just `false`.
        self::assertFalse($probe->isReachable('not-a-url'));
    }
}
