<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use AgenticAi\Ch04\ResearchLoop\Exception\InvalidToolInputException;

/**
 * The one tool the agent has, and its ACI boundary (port of `src/tools.ts`).
 *
 * Teaching point: the Agent-Computer Interface is a contract, not a suggestion.
 * {@see definition()} is the JSON schema the *model* sees; {@see validate()} is
 * what actually gates execution. Every `tool_use` block is validated before
 * {@see search()} runs, so malformed model output can never reach real code.
 */
final readonly class WebSearchTool
{
    public const string NAME = 'web_search';

    public const string DESCRIPTION = 'Search the web for a short factual answer. Use a specific, focused query.';

    public const string QUERY_DESCRIPTION = 'The search query (3+ characters).';

    /** The TypeScript original sleeps 120 ms to make the demo feel real. */
    public const int LATENCY_MICROSECONDS = 120_000;

    /** @param int $latencyMicroseconds simulated network latency; tests pass 0 so the suite never sleeps */
    public function __construct(private int $latencyMicroseconds = self::LATENCY_MICROSECONDS)
    {
    }

    /**
     * The Anthropic tool definition sent with every `messages.create` call.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => self::NAME,
            'description' => self::DESCRIPTION,
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'query' => [
                        'type' => 'string',
                        'description' => self::QUERY_DESCRIPTION,
                    ],
                ],
                'required' => ['query'],
            ],
        ];
    }

    /**
     * Narrow the model's raw arguments into the validated value object.
     * Unknown keys are ignored, exactly as zod's default `strip` behaviour.
     *
     * @param array<string, mixed> $input
     */
    public function validate(array $input): WebSearchInput
    {
        $query = $input['query'] ?? null;
        if (!is_string($query)) {
            throw new InvalidToolInputException('web_search requires a string "query" argument.');
        }

        return new WebSearchInput($query);
    }

    /**
     * Stand-in for a real search API (Tavily, Brave, Exa, …). Replace this body
     * to wire in a real provider — nothing else in the loop has to change.
     */
    public function search(WebSearchInput $input): string
    {
        if ($this->latencyMicroseconds > 0) {
            usleep($this->latencyMicroseconds);
        }

        return sprintf(
            "[web_search result for \"%s\"]\nSource: https://example.com/search?q=%s\n"
            . 'Summary: This is a synthetic result. In a real deployment, replace search() with a call to '
            . 'Tavily, Brave Search, or Exa and return the snippet + URL here. '
            . 'The agent will cite whatever you return.',
            $input->query,
            rawurlencode($input->query),
        );
    }
}
