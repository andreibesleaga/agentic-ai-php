<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Support;

use AgenticAi\Ch04\ResearchLoop\Anthropic\ContentBlocks;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageRequest;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageResponse;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessagesClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\OfflineClient;

require_once __DIR__ . '/FaultSchedule.php';
require_once __DIR__ . '/FaultErrors.php';

/**
 * A model client that fails on purpose, call by call, following a schedule.
 *
 * An `ok` entry hands the call to the example's own offline client. When the
 * schedule is used up, every further call is `ok`. Nothing here sleeps, reads
 * a clock or opens a socket: the errors are the SDK's own error classes, built
 * from in-memory PSR-7 objects.
 *
 * `truncated` and `noisy` do not advance the offline client: they return a
 * text reply built from the offline answer. `invalid_json` returns a reply with
 * no content block the loop can use (the replies of this example are prose, not
 * JSON). `wrong_shape` returns a tool call whose `query` is not a string.
 */
final class FaultClient implements MessagesClient
{
    private int $calls = 0;

    /** @param list<string> $schedule */
    public function __construct(
        private readonly array $schedule,
        private readonly MessagesClient $inner = new OfflineClient(),
    ) {
    }

    public function isLive(): bool
    {
        return false;
    }

    public function callCount(): int
    {
        return $this->calls;
    }

    public function create(MessageRequest $request): MessageResponse
    {
        $fault = $this->schedule[$this->calls] ?? FaultSchedule::OK;
        $this->calls++;

        return match ($fault) {
            FaultSchedule::OK => $this->inner->create($request),
            'call_error', 'timeout', 'rate_limit' => throw FaultErrors::for($fault),
            'truncated' => $this->reply([['type' => 'text', 'text' => $this->halfAnAnswer()]], 'max_tokens'),
            'invalid_json' => $this->reply([['type' => 'unknown']], 'end_turn'),
            'wrong_shape' => $this->reply([$this->toolUseWithNumericQuery()], 'tool_use'),
            'empty' => $this->reply([['type' => 'text', 'text' => '']], 'end_turn'),
            'noisy' => $this->reply([['type' => 'text', 'text' => $this->noisyAnswer()]], 'end_turn'),
            default => throw new \InvalidArgumentException("unknown fault: {$fault}"),
        };
    }

    /** @param list<array<string, mixed>> $blocks */
    private function reply(array $blocks, string $stopReason): MessageResponse
    {
        return new MessageResponse(new ContentBlocks($blocks), $stopReason);
    }

    private function halfAnAnswer(): string
    {
        return substr(OfflineClient::ANSWER, 0, intdiv(strlen(OfflineClient::ANSWER), 2));
    }

    private function noisyAnswer(): string
    {
        return "Sure, here is the answer:\n```\n" . OfflineClient::ANSWER . "\n```\nHope this helps.";
    }

    /** @return array<string, mixed> */
    private function toolUseWithNumericQuery(): array
    {
        return ['type' => 'tool_use', 'id' => 'toolu_fault_1', 'name' => 'web_search', 'input' => ['query' => 42]];
    }
}
