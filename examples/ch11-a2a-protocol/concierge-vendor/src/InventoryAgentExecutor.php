<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\Interfaces\AgentExecutor;
use A2A\Interfaces\ExecutionEventBus;
use A2A\Interfaces\MessageHandlerInterface;
use A2A\Models\RequestContext;
use A2A\Models\TaskArtifactUpdateEvent;
use A2A\Models\TaskState;
use A2A\Models\TaskStatus;
use A2A\Models\TaskStatusUpdateEvent;
use A2A\Models\v030\Message;

/**
 * Port of `runInventoryExecutor()` in `src/vendor.ts` — the Vendor's actual work.
 *
 * The SDK routes the two methods this example exposes down two different
 * extension points: `message/stream` runs an {@see AgentExecutor} and turns
 * everything it publishes on the {@see ExecutionEventBus} into SSE frames,
 * while `message/send` runs the registered {@see MessageHandlerInterface}s and
 * folds their result into the returned Task. Both are the same inventory
 * lookup, so one class implements both interfaces rather than duplicating it.
 *
 * The streaming path publishes exactly the vendor.ts sequence:
 * status `working` → artifact-update → status `completed` (final).
 */
final class InventoryAgentExecutor implements AgentExecutor, MessageHandlerInterface
{
    public function __construct(private readonly InventoryReport $report)
    {
    }

    public function execute(RequestContext $requestContext, ExecutionEventBus $eventBus): void
    {
        $taskId = $requestContext->taskId;
        $contextId = $requestContext->contextId;

        $eventBus->publish(new TaskStatusUpdateEvent(
            $taskId,
            $contextId,
            new TaskStatus(TaskState::WORKING),
        ));

        $eventBus->publish(new TaskArtifactUpdateEvent(
            $taskId,
            $contextId,
            $this->report->forParts($requestContext->userMessage->getParts()),
        ));

        $eventBus->publish(new TaskStatusUpdateEvent(
            $taskId,
            $contextId,
            new TaskStatus(TaskState::COMPLETED),
            final: true,
        ));
    }

    public function cancelTask(string $taskId, ExecutionEventBus $eventBus): void
    {
        $eventBus->publish(new TaskStatusUpdateEvent(
            $taskId,
            $taskId,
            new TaskStatus(TaskState::CANCELED),
            final: true,
        ));
    }

    /** Every message with content is an inventory question for this agent. */
    public function canHandle(Message $message): bool
    {
        return $message->getParts() !== [];
    }

    /**
     * The `message/send` arm: no streaming, one already-completed Task carrying
     * the same Artifact the stream would have emitted. `$fromAgent` is the
     * caller's self-declared name; the SDK already records it in the Task's
     * metadata, and this agent serves every caller identically.
     *
     * @return array{artifacts: array<mixed>, status: array{state: string}}
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter") — the signature is fixed
     * by the SDK's MessageHandlerInterface; `$fromAgent` is deliberately ignored.
     */
    public function handle(Message $message, string $fromAgent): array
    {
        return [
            'artifacts' => [$this->report->forParts($message->getParts())],
            'status' => ['state' => TaskState::COMPLETED->value],
        ];
    }
}
