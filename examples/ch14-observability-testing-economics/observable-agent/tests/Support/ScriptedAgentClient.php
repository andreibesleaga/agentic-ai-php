<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Support;

use AgenticAi\Ch14\ObservableAgent\Loop\AgentClient;
use AgenticAi\Ch14\ObservableAgent\Loop\ChatReply;

/**
 * Returns the caller's replies in order, and records the model each call was
 * made with.
 *
 * Scripting token spend precisely is what makes the budget and circuit-breaker
 * tests possible at all: the guards are arithmetic on a running total, so a
 * test that cannot control that total cannot test them. When the script runs
 * out, the last reply repeats — the iteration-cap test relies on that.
 */
final class ScriptedAgentClient implements AgentClient
{
    /** @var list<string> the model id used on each call, in order */
    public array $models = [];

    private int $index = 0;

    /** @param list<ChatReply> $replies */
    public function __construct(private readonly array $replies)
    {
    }

    public function chat(string $model, int $maxTokens, array $messages): ChatReply
    {
        $this->models[] = $model;
        $reply = $this->replies[$this->index] ?? $this->replies[count($this->replies) - 1];
        $this->index++;

        return $reply;
    }

    public function calls(): int
    {
        return count($this->models);
    }
}
