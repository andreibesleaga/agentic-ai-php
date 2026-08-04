<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use A2A\Events\ExecutionEventBusImpl;
use A2A\Models\Message;
use A2A\Models\RequestContext;
use A2A\Models\TaskArtifactUpdateEvent;
use A2A\Models\TaskStatusUpdateEvent;
use AgenticAi\Ch11\ConciergeVendor\InventoryAgentExecutor;
use AgenticAi\Ch11\ConciergeVendor\InventoryReport;
use AgenticAi\Ch11\ConciergeVendor\Llm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The executor drives the stream, so its event sequence is the contract the SSE
 * frames are merely a rendering of. Asserted here on the bus, with no server.
 */
#[CoversClass(InventoryAgentExecutor::class)]
#[CoversClass(InventoryReport::class)]
final class InventoryAgentExecutorTest extends TestCase
{
    private static function executor(): InventoryAgentExecutor
    {
        return new InventoryAgentExecutor(new InventoryReport(new Llm()));
    }

    /**
     * @param  list<array<string, mixed>> $parts
     * @return list<object>
     */
    private static function runStream(array $parts): array
    {
        $bus = new ExecutionEventBusImpl();
        $published = [];
        $bus->subscribe('task-1', static function (object $event) use (&$published): void {
            $published[] = $event;
        });

        $message = Message::fromArray(['messageId' => 'm-1', 'role' => 'user', 'parts' => $parts]);
        self::executor()->execute(new RequestContext($message, 'task-1', 'context-1'), $bus);

        return $published;
    }

    /** @return list<array<string, mixed>> */
    private static function inventoryParts(string $productId = 'SKU-42'): array
    {
        return [
            ['kind' => 'text', 'text' => 'Check inventory and lead time for the requested SKU.'],
            ['kind' => 'data', 'data' => ['productId' => $productId]],
        ];
    }

    public function test_it_publishes_working_then_the_artifact_then_completed(): void
    {
        $published = self::runStream(self::inventoryParts());

        self::assertCount(3, $published);
        self::assertInstanceOf(TaskStatusUpdateEvent::class, $published[0]);
        self::assertInstanceOf(TaskArtifactUpdateEvent::class, $published[1]);
        self::assertInstanceOf(TaskStatusUpdateEvent::class, $published[2]);

        self::assertSame('working', $published[0]->getStatus()->getState()->value);
        self::assertFalse($published[0]->isFinal());
        self::assertSame('completed', $published[2]->getStatus()->getState()->value);
        self::assertTrue($published[2]->isFinal(), 'the terminal event must be marked final');
    }

    public function test_the_artifact_carries_a_text_part_and_a_structured_data_part(): void
    {
        $published = self::runStream(self::inventoryParts());

        self::assertInstanceOf(TaskArtifactUpdateEvent::class, $published[1]);
        $artifact = $published[1]->getArtifact()->toArray();

        self::assertSame('inventory-status', $artifact['name']);
        self::assertSame([
            ['kind' => 'text', 'text' => 'Stock for SKU-42: 42 units, 3-day lead time.'],
            ['kind' => 'data', 'data' => ['productId' => 'SKU-42', 'inStock' => 42, 'leadTimeDays' => 3]],
        ], $artifact['parts']);
    }

    public function test_every_event_carries_the_task_and_context_ids_from_the_request(): void
    {
        foreach (self::runStream(self::inventoryParts()) as $event) {
            self::assertTrue(method_exists($event, 'getTaskId'));
            self::assertSame('task-1', $event->getTaskId());
            self::assertSame('context-1', $event->getContextId());
        }
    }

    public function test_a_message_without_a_data_part_reports_an_unknown_product(): void
    {
        $published = self::runStream([['kind' => 'text', 'text' => 'Anything in stock?']]);

        self::assertInstanceOf(TaskArtifactUpdateEvent::class, $published[1]);
        $parts = $published[1]->getArtifact()->toArray()['parts'];

        self::assertSame('Stock for UNKNOWN: 42 units, 3-day lead time.', $parts[0]['text']);
        self::assertSame('UNKNOWN', $parts[1]['data']['productId']);
    }

    public function test_cancellation_publishes_a_final_canceled_status(): void
    {
        $bus = new ExecutionEventBusImpl();
        $published = [];
        $bus->subscribe('task-9', static function (object $event) use (&$published): void {
            $published[] = $event;
        });

        self::executor()->cancelTask('task-9', $bus);

        self::assertCount(1, $published);
        self::assertInstanceOf(TaskStatusUpdateEvent::class, $published[0]);
        self::assertSame('canceled', $published[0]->getStatus()->getState()->value);
    }
}
