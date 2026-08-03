<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use AgenticAi\Ch04\ResearchLoop\Exception\ScriptDrainedException;

/**
 * The test fake: an ordered queue of canned turns, plus a record of every
 * request the loop actually sent.
 *
 * This is the PHP twin of `mockClient([...])` in `tests/loop.test.ts` — same
 * semantics, including "throw when the script runs dry" so a test that makes
 * more model calls than it scripted fails loudly.
 */
final class ScriptedClient implements MessagesClient
{
    /** @var list<MessageResponse> */
    private array $queue;

    /** @var list<MessageRequest> */
    private array $calls = [];

    /** @param list<MessageResponse> $responses returned in order */
    public function __construct(array $responses)
    {
        $this->queue = array_values($responses);
    }

    public function isLive(): bool
    {
        return false;
    }

    public function create(MessageRequest $request): MessageResponse
    {
        $this->calls[] = $request;

        $next = array_shift($this->queue);
        if ($next === null) {
            throw new ScriptDrainedException(sprintf(
                'ScriptedClient: no more responses queued (call #%d).',
                count($this->calls),
            ));
        }

        return $next;
    }

    /**
     * Every request the loop sent, in order — lets a test assert on the
     * *payload* rather than on a mock call count.
     *
     * @return list<MessageRequest>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    public function callCount(): int
    {
        return count($this->calls);
    }
}
