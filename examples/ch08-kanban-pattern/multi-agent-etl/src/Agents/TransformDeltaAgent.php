<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Agents;

use NeuronAI\Agent\Agent;
use NeuronAI\Agent\SystemPrompt;
use NeuronAI\Providers\AIProviderInterface;

/**
 * Transform Delta — Data Normalization Engineer. No tools: it works purely on the
 * two extractions quoted into its prompt by `{taskResult:task1}` /
 * `{taskResult:task2}`.
 *
 * The TypeScript original pins this agent to OpenAI `gpt-4o` with a comment
 * explaining why: KaibanJS sends `temperature` and `top_p` together, a pairing
 * newer Anthropic models reject. NeuronAI has no such constraint — it sends only
 * what you configure — but the model id is kept so the port reads the same.
 */
final class TransformDeltaAgent extends Agent
{
    public const string NAME = 'Transform Delta';

    public function __construct(private readonly AIProviderInterface $aiProvider)
    {
        parent::__construct();
    }

    #[\Override]
    protected function provider(): AIProviderInterface
    {
        return $this->aiProvider;
    }

    #[\Override]
    protected function instructions(): string
    {
        return (string) new SystemPrompt(
            background: [
                'You are ' . self::NAME . ', a Data Normalization Engineer.',
                'Goal: Cleanse raw extracted data from multiple sources and format it strictly into a predefined JSON schema.',
                'Background: Specialist in data integrity, ISO date formatting, currency normalization, and JSON serialization.',
            ],
        );
    }
}
