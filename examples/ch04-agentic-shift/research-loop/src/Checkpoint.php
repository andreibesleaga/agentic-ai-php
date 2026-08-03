<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use AgenticAi\Ch04\ResearchLoop\Anthropic\ContentBlocks;

/**
 * One research thread's entire durable state.
 *
 * Deliberately *mutable* — unlike most value objects in this repo. A checkpoint
 * is the accumulating transcript of a live session, and the TypeScript original
 * pushes onto it in place; a `with*()`-per-turn copy would obscure the one idea
 * the chapter is teaching. The on-disk schema is byte-compatible with the
 * TypeScript and Python ports:
 *
 *     {"threadId": "...", "messages": [...], "iter": 0}
 *
 * @phpstan-type WireMessage array{role: string, content: string|list<array<string, mixed>>}
 */
final class Checkpoint
{
    /** @param list<WireMessage> $messages */
    public function __construct(
        public readonly string $threadId,
        private array $messages = [],
        private int $iter = 0,
    ) {
    }

    /** @return list<WireMessage> */
    public function messages(): array
    {
        return $this->messages;
    }

    public function iter(): int
    {
        return $this->iter;
    }

    public function isFresh(): bool
    {
        return $this->messages === [];
    }

    public function appendUserGoal(string $goal): void
    {
        $this->messages[] = ['role' => 'user', 'content' => $goal];
    }

    public function appendAssistant(ContentBlocks $content): void
    {
        $this->messages[] = ['role' => 'assistant', 'content' => $content->blocks];
    }

    /**
     * All results from one assistant turn travel back in a *single* user
     * message — that is what the Messages API expects for parallel tool calls.
     *
     * @param list<array<string, mixed>> $results
     */
    public function appendToolResults(array $results): void
    {
        $this->messages[] = ['role' => 'user', 'content' => $results];
    }

    public function advance(): void
    {
        $this->iter++;
    }

    /**
     * The saved session's final answer, if it already ended with one.
     *
     * A checkpoint whose last turn is an assistant message with no pending
     * `tool_use` is a finished session: replaying it must not call the model.
     */
    public function cachedAnswer(): ?string
    {
        $last = $this->messages === [] ? null : $this->messages[count($this->messages) - 1];
        if ($last === null || $last['role'] !== 'assistant' || is_string($last['content'])) {
            return null;
        }

        $content = new ContentBlocks($last['content']);

        return $content->hasToolUse() ? null : $content->text();
    }

    /**
     * The transcript plus one extra user turn, without mutating this
     * checkpoint — used for the best-effort call at the iteration ceiling.
     *
     * @return list<WireMessage>
     */
    public function messagesWith(string $userText): array
    {
        return [...$this->messages, ['role' => 'user', 'content' => $userText]];
    }

    /** @return array{threadId: string, messages: list<WireMessage>, iter: int} */
    public function toArray(): array
    {
        return [
            'threadId' => $this->threadId,
            'messages' => $this->messages,
            'iter' => $this->iter,
        ];
    }
}
