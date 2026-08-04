<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/** What one role may ask for: which models, how many tokens, which tools. */
final readonly class PolicyRole
{
    /** A `tools` entry of `*` means "any tool". */
    public const string WILDCARD_TOOL = '*';

    /**
     * @param list<string> $allowedModels
     * @param list<string> $tools
     */
    public function __construct(
        public array $allowedModels,
        public int $maxTokens,
        public array $tools,
    ) {
    }

    public function allowsModel(string $model): bool
    {
        return in_array($model, $this->allowedModels, true);
    }

    public function allowsTool(string $toolName): bool
    {
        return in_array(self::WILDCARD_TOOL, $this->tools, true)
            || in_array($toolName, $this->tools, true);
    }

    public function allowsAnyTool(): bool
    {
        return in_array(self::WILDCARD_TOOL, $this->tools, true);
    }
}
