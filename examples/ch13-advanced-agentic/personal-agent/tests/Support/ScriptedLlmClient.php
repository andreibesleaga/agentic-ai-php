<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmMessage;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmProfile;

/**
 * A model whose every turn the test wrote in advance.
 *
 * It records what it was sent, which is how the image-forwarding and
 * conversation-shape assertions are made without a network: the messages the
 * orchestrator built are right here, typed. Running past the end of the script
 * repeats the last turn, so an "always calls a tool" stub is a one-element
 * script and the budget test has something to stop.
 */
final class ScriptedLlmClient implements LlmClient
{
    /** @var list<list<LlmMessage>> the conversation as it stood at each call */
    public array $received = [];

    /** @var list<LlmProfile> */
    public array $profiles = [];

    /** @param list<LlmCallResult> $script */
    public function __construct(private readonly array $script)
    {
    }

    public function isLive(): bool
    {
        return false;
    }

    public function call(LlmProfile $profile, array $messages): LlmCallResult
    {
        $this->received[] = $messages;
        $this->profiles[] = $profile;

        return $this->script[min(\count($this->received) - 1, \count($this->script) - 1)];
    }

    public function calls(): int
    {
        return \count($this->received);
    }
}
