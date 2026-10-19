<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\Approval;

/**
 * What a specialist hands back to the supervisor.
 *
 * `$approval` being non-null is the human-in-the-loop signal: the worker has
 * decided, in code, that this turn does not resolve inside the agent.
 */
final readonly class WorkerReply
{
    /**
     * @param  list<ToolCall>  $toolCalls
     * @param  list<string>  $actionsTaken
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") — an immutable reply record, not a
     * behavioural method; its five fields are the reply contract every worker returns, and
     * splitting them into sub-objects would hide that contract from the reader.
     */
    public function __construct(
        public string $agentName,
        public string $text,
        public array $toolCalls = [],
        public array $actionsTaken = [],
        public ?Approval $approval = null,
    ) {
    }

    public function requiresHumanApproval(): bool
    {
        return $this->approval !== null;
    }
}
