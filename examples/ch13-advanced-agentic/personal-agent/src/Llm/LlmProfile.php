<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/**
 * The fixed half of every model call: which model, under what instructions,
 * offering which tools, capped at how many output tokens.
 *
 * The TypeScript original bundles these together with the conversation in one
 * `LlmCallArgs`. Splitting them says something true that the original leaves
 * implicit — the profile is decided once, at the edge, and the messages are the
 * only thing that changes between iterations of the tool-use loop. It also
 * keeps {@see LlmClient::call()} to two arguments, which is this repository's
 * parameter budget doing its job.
 */
final readonly class LlmProfile
{
    /** The TypeScript original's per-call cap, preserved exactly. */
    public const int DEFAULT_MAX_TOKENS = 1024;

    /** @param list<LlmTool> $tools */
    public function __construct(
        public string $model,
        public string $system,
        public array $tools,
        public int $maxTokens = self::DEFAULT_MAX_TOKENS,
    ) {
    }
}
