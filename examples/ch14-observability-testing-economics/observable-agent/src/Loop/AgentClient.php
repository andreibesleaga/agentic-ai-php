<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

/**
 * The ReAct loop's model client — OpenAI *chat completions* shaped.
 *
 * Deliberately narrow: one method, three arguments, one return type. That is
 * what lets a test script an entire eight-iteration run, token by token,
 * without touching the network or the provider SDK's types.
 *
 * This interface has **no relationship** to
 * {@see \AgenticAi\Ch14\ObservableAgent\Verification\VerifierClient}, and that
 * separation is load-bearing rather than incidental — see §14.6.2 and the
 * README's *The two-client split* section.
 */
interface AgentClient
{
    /**
     * @param list<array{role: string, content: string}> $messages
     */
    public function chat(string $model, int $maxTokens, array $messages): ChatReply;
}
