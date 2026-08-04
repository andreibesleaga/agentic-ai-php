<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\ConciergeResult;
use AgenticAi\Ch11\ConciergeVendor\Exception\StreamFailedException;
use AgenticAi\Ch11\ConciergeVendor\StreamEventCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Concierge's event reducer, driven by synthetic frames.
 *
 * Two payload shapes matter: the SDK's JSON-RPC envelope (deviation 3) and the
 * bare event the TypeScript Vendor emits. Accepting both is what makes this
 * client work against either implementation.
 */
#[CoversClass(StreamEventCollector::class)]
#[CoversClass(ConciergeResult::class)]
final class StreamEventCollectorTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function artifact(): array
    {
        return [
            'artifactId' => 'inventory-status',
            'name' => 'inventory-status',
            'parts' => [
                ['kind' => 'text', 'text' => 'Stock for SKU-42: 42 units, 3-day lead time.'],
                ['kind' => 'data', 'data' => ['productId' => 'SKU-42', 'inStock' => 42, 'leadTimeDays' => 3]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed> $event
     * @return array<string, mixed>
     */
    private static function envelope(array $event): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'result' => $event];
    }

    /** Replays the Vendor's three events, either enveloped (PHP) or bare (TypeScript). */
    private static function replay(StreamEventCollector $collector, bool $enveloped): void
    {
        $wrap = static fn (array $event): array => $enveloped ? self::envelope($event) : $event;

        $collector($wrap([
            'kind' => 'status-update',
            'taskId' => 'task-1',
            'status' => ['state' => 'working', 'timestamp' => '2026-01-01T00:00:00+00:00'],
            'final' => false,
        ]));
        $collector($wrap(['kind' => 'artifact-update', 'taskId' => 'task-1', 'artifact' => self::artifact()]));
        $collector($wrap([
            'kind' => 'status-update',
            'taskId' => 'task-1',
            'status' => ['state' => 'completed'],
            'final' => true,
        ]));
    }

    public function test_it_unwraps_the_json_rpc_envelope_the_sdk_streams(): void
    {
        $collector = new StreamEventCollector();
        self::replay($collector, enveloped: true);

        $result = $collector->result();

        self::assertSame('task-1', $result->taskId);
        self::assertSame(['working', 'completed'], $result->observedStates);
        self::assertSame('Stock for SKU-42: 42 units, 3-day lead time.', $result->text());
        self::assertSame(
            ['productId' => 'SKU-42', 'inStock' => 42, 'leadTimeDays' => 3],
            $result->data(),
        );
    }

    public function test_it_also_reads_the_bare_events_the_typescript_vendor_emits(): void
    {
        $collector = new StreamEventCollector();
        self::replay($collector, enveloped: false);

        self::assertSame(['working', 'completed'], $collector->result()->observedStates);
        self::assertSame('task-1', $collector->result()->taskId);
    }

    public function test_it_ignores_the_sdk_close_frame_and_unknown_events(): void
    {
        $collector = new StreamEventCollector();
        $collector(['kind' => 'artifact-update', 'taskId' => 't', 'artifact' => self::artifact()]);
        $collector([]);
        $collector(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['code' => -32603, 'message' => 'boom']]);
        $collector(self::envelope(['kind' => 'something-else', 'taskId' => 't']));

        self::assertSame([], $collector->result()->observedStates);
    }

    public function test_it_reports_the_first_task_id_it_sees(): void
    {
        $collector = new StreamEventCollector();
        $collector(self::envelope(['kind' => 'status-update', 'taskId' => 'first', 'status' => ['state' => 'working']]));
        $collector(self::envelope(['kind' => 'artifact-update', 'taskId' => 'second', 'artifact' => self::artifact()]));

        self::assertSame('first', $collector->result()->taskId);
    }

    public function test_it_fails_when_the_stream_ends_without_an_artifact(): void
    {
        $collector = new StreamEventCollector();
        $collector(self::envelope(['kind' => 'status-update', 'taskId' => 't', 'status' => ['state' => 'working']]));

        $this->expectException(StreamFailedException::class);
        $this->expectExceptionMessage('Stream ended without taskId or artifact');

        $collector->result();
    }

    public function test_it_reports_progress_lines_in_the_order_they_stream(): void
    {
        $lines = [];
        $collector = new StreamEventCollector(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $collector(self::envelope(['kind' => 'status-update', 'taskId' => 't', 'status' => ['state' => 'working']]));
        $collector(self::envelope(['kind' => 'artifact-update', 'taskId' => 't', 'artifact' => self::artifact()]));
        $collector(self::envelope(['kind' => 'status-update', 'taskId' => 't', 'status' => ['state' => 'completed']]));

        self::assertSame([
            'Task t status: working',
            'Artifact text: Stock for SKU-42: 42 units, 3-day lead time.',
            'Artifact data: {"productId":"SKU-42","inStock":42,"leadTimeDays":3}',
            'Task t status: completed',
        ], $lines);
    }

    public function test_an_artifact_without_parts_yields_no_text_or_data(): void
    {
        $result = new ConciergeResult('t', ['name' => 'inventory-status'], []);

        self::assertNull($result->text());
        self::assertNull($result->data());
    }
}
