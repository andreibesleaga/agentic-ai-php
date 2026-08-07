<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageRequest;

/**
 * Everything the loop needs that is not state. Resolved at the edge
 * (`bin/main.php`), so the loop reads no environment variable.
 *
 * The values are the TypeScript original's, verbatim — they are printed in the
 * book.
 */
final readonly class LoopConfig
{
    public const string DEFAULT_MODEL = 'claude-sonnet-4-6';

    public const int MAX_ITER = 6;

    public const int MAX_TOKENS = 1024;

    public function __construct(
        public string $model = self::DEFAULT_MODEL,
        public int $maxIter = self::MAX_ITER,
        public int $maxTokens = self::MAX_TOKENS,
    ) {
    }

    /**
     * Turn config + transcript into one call. Keeping this here means the loop
     * itself never names the wire DTO — it only knows "ask the model again".
     *
     * @param list<array{role: string, content: string|list<array<string, mixed>>}> $messages
     * @param list<array<string, mixed>>                                            $tools    omitted on the ceiling turn
     */
    public function request(array $messages, array $tools = []): MessageRequest
    {
        return new MessageRequest($this->model, $this->maxTokens, $messages, $tools);
    }
}
