<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * The local-first model settings the report resolves and prints.
 *
 * The defaults are copied verbatim from the TypeScript workstation's
 * `docker-compose.yml` (Ollama on port 11434) and `.continue/config.yaml`
 * (qwen2.5-coder chat + autocomplete tiers). Keeping the exact values matters:
 * they are printed in the book, and a reader who starts the TypeScript
 * workspace's Ollama container gets a daemon this console can actually find.
 *
 * Nothing here calls a model. These values are reported, not used.
 */
final readonly class LocalModels
{
    public const string DEFAULT_OLLAMA_HOST = 'http://127.0.0.1:11434';
    public const string DEFAULT_CHAT_MODEL = 'qwen2.5-coder:7b';
    public const string DEFAULT_AUTOCOMPLETE_MODEL = 'qwen2.5-coder:1.5b';

    public function __construct(
        public string $ollamaHost = self::DEFAULT_OLLAMA_HOST,
        public string $chatModel = self::DEFAULT_CHAT_MODEL,
        public string $autocompleteModel = self::DEFAULT_AUTOCOMPLETE_MODEL,
    ) {
    }
}
