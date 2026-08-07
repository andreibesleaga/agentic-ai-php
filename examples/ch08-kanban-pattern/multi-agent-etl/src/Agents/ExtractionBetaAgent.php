<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Agents;

use AgenticAi\Ch08\MultiAgentEtl\Tools\ReadPricingTool;
use NeuronAI\Agent\Agent;
use NeuronAI\Agent\SystemPrompt;
use NeuronAI\Providers\AIProviderInterface;

/**
 * Extraction Beta — Tabular Data Analyst.
 *
 * Same persona strings as the TypeScript original; the tool changed from
 * Firecrawl (HTTP + API key) to a local CSV read.
 */
final class ExtractionBetaAgent extends Agent
{
    public const string NAME = 'Extraction Beta';

    public function __construct(
        private readonly AIProviderInterface $aiProvider,
        private readonly ReadPricingTool $pricingTool,
    ) {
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
                'You are ' . self::NAME . ', a Tabular Data Analyst.',
                'Goal: Extract and analyze historical vendor pricing and procurement records from XLS/CSV endpoints.',
                'Background: Specialist in reading tabular data, identifying discrepancies, and processing spreadsheets.',
            ],
        );
    }

    #[\Override]
    protected function tools(): array
    {
        return [$this->pricingTool];
    }
}
