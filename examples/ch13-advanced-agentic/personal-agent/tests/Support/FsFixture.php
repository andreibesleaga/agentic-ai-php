<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\Diagnostics;
use AgenticAi\Ch13\PersonalAgent\FsCapabilities;
use AgenticAi\Ch13\PersonalAgent\FsServerFactory;
use AgenticAi\Ch13\PersonalAgent\Sandbox;

/**
 * One wired-up filesystem server, one dialogue, no process boundary.
 *
 * Real `Server`, real attribute discovery, real schema validation, real
 * JSON-RPC frames — just no subprocess, so these run in milliseconds. The
 * process boundary itself is covered in `tests/E2E`.
 *
 * Diagnostics point at an in-memory stream rather than STDERR, so a test can
 * read them back and the runner's own output stays clean: the same discipline
 * the real server applies, with the destination swapped.
 */
final class FsFixture
{
    private const string PROTOCOL_VERSION = '2025-11-25';

    /** @var resource */
    private $diagnosticsStream;

    private readonly FsCapabilities $capabilities;

    public function __construct(string $root)
    {
        $stream = fopen('php://memory', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Could not open an in-memory diagnostics stream.');
        }
        $this->diagnosticsStream = $stream;
        $this->capabilities = new FsCapabilities(Sandbox::rootedAt($root), new Diagnostics($stream));
    }

    public function capabilities(): FsCapabilities
    {
        return $this->capabilities;
    }

    /** Everything the handlers wrote to their diagnostics stream so far. */
    public function diagnostics(): string
    {
        rewind($this->diagnosticsStream);

        return (string) stream_get_contents($this->diagnosticsStream);
    }

    /**
     * Drive a full session: initialize, initialized, then the caller's requests.
     *
     * @param list<array<string, mixed>> $requests
     *
     * @return list<array<string, mixed>> the decoded server frames, in order
     */
    public function exchange(array $requests): array
    {
        $frames = [
            self::encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'capabilities' => new \stdClass(),
                    'clientInfo' => ['name' => 'ch13-fs-test-client', 'version' => '0.0.1'],
                ],
            ]),
            self::encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']),
        ];
        foreach ($requests as $request) {
            $frames[] = self::encode($request);
        }

        $recorder = new FrameRecorder($frames);
        FsServerFactory::build($this->capabilities)->run($recorder);

        return array_map(self::decode(...), $recorder->received());
    }

    /** @return array<string, mixed> */
    public static function listTools(int $id = 2): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/list'];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public static function callTool(string $name, array $arguments, int $id = 2): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => 'tools/call',
            // No arguments must travel as the JSON object `{}`: the SDK refuses
            // a `tools/call` whose `arguments` is a JSON array.
            'params' => ['name' => $name, 'arguments' => $arguments === [] ? new \stdClass() : $arguments],
        ];
    }

    /** @param array<string, mixed> $frame */
    private static function encode(array $frame): string
    {
        return json_encode($frame, \JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private static function decode(string $frame): array
    {
        $decoded = json_decode($frame, true, 512, \JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Server frame was not a JSON object: ' . $frame);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
