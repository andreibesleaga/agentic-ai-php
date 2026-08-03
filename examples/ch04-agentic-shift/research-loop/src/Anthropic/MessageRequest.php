<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

/**
 * One `POST /v1/messages` call — exactly the slice of the Messages API this
 * example uses. `model` and `maxTokens` carry the TypeScript original's values.
 */
final readonly class MessageRequest
{
    /**
     * @param list<array{role: string, content: string|list<array<string, mixed>>}> $messages
     * @param list<array<string, mixed>>                                            $tools    empty on the ceiling turn
     */
    public function __construct(
        public string $model,
        public int $maxTokens,
        public array $messages,
        public array $tools = [],
    ) {
    }

    /**
     * The wire body. Note `max_tokens` / `input_schema`: the REST API is
     * snake_case even though the PHP side is camelCase.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = [
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'messages' => $this->messages,
        ];

        // The API wants `tools` omitted entirely, not sent as an empty array.
        if ($this->tools !== []) {
            $payload['tools'] = $this->tools;
        }

        return $payload;
    }
}
