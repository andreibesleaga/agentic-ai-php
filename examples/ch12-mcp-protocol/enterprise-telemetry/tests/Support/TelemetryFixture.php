<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch12\EnterpriseTelemetry\Support;

use AgenticAi\Ch12\EnterpriseTelemetry\Diagnostics;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryBackend;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryCapabilities;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetryServerFactory;
use AgenticAi\Ch12\EnterpriseTelemetry\TelemetrySummarizer;
use AgenticAi\Ch12\EnterpriseTelemetry\TemplateSummarizer;

/**
 * One wired-up server, one dialogue, no process boundary.
 *
 * Diagnostics are pointed at an in-memory stream rather than STDERR, so a test
 * can read them back and the test runner's own output stays clean — the same
 * discipline the real server applies, with the destination swapped.
 */
final class TelemetryFixture
{
    public const string CUSTOMER_ID = 'CUST-12345';

    public const string TOO_SHORT_CUSTOMER_ID = 'x';

    private const string PROTOCOL_VERSION = '2025-11-25';

    /** @var resource */
    private $diagnosticsStream;

    private readonly TelemetryCapabilities $capabilities;

    public function __construct(?TelemetrySummarizer $summarizer = null)
    {
        $stream = fopen('php://memory', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Could not open an in-memory diagnostics stream.');
        }
        $this->diagnosticsStream = $stream;

        $this->capabilities = new TelemetryCapabilities(
            new TelemetryBackend(new FixedClock()),
            $summarizer ?? new TemplateSummarizer(),
            new Diagnostics($stream),
        );
    }

    public function capabilities(): TelemetryCapabilities
    {
        return $this->capabilities;
    }

    /** Everything the handler wrote to its diagnostics stream so far. */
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
                    'clientInfo' => ['name' => 'telemetry-test-client', 'version' => '0.0.1'],
                ],
            ]),
            self::encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']),
        ];
        foreach ($requests as $request) {
            $frames[] = self::encode($request);
        }

        $recorder = new FrameRecorder($frames);
        TelemetryServerFactory::build($this->capabilities)->run($recorder);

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
    public static function callTool(array $arguments, int $id = 2): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => 'tools/call',
            'params' => ['name' => TelemetryCapabilities::TOOL_NAME, 'arguments' => $arguments],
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
