<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

/**
 * The keyless lane: answers in one turn, always emitting the `FINAL:` stop
 * token.
 *
 * Keeping the stub to a single iteration is the honest choice. It exercises
 * the loop's happy path — plan, stop token, verify, typed `Result` — end to
 * end without pretending a canned string is reasoning. The guardrail and
 * circuit-breaker paths are exercised by the test fakes instead, which can
 * script token spend precisely; that is what test doubles are *for*, and what
 * a stub should not try to be.
 */
final class OfflineAgentClient implements AgentClient
{
    public const string NOTE = '[offline] no OPENROUTER_API_KEY set - deterministic stub reply.';

    private const int CHARS_PER_TOKEN = 4;

    public function chat(string $model, int $maxTokens, array $messages): ChatReply
    {
        $goal = $messages[0]['content'] ?? '';
        $text = self::NOTE . ' FINAL: offline stub answer for goal: ' . $goal;

        $promptChars = 0;
        foreach ($messages as $message) {
            $promptChars += strlen($message['content']);
        }

        return new ChatReply(
            content: $text,
            promptTokens: $this->estimate($promptChars),
            completionTokens: $this->estimate(strlen($text)),
        );
    }

    /** `ceil(chars / 4)` — the same crude, deterministic estimate ch03 uses. */
    private function estimate(int $chars): int
    {
        return intdiv($chars + self::CHARS_PER_TOKEN - 1, self::CHARS_PER_TOKEN);
    }
}
