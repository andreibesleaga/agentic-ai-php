<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Agents;

use NeuronAI\Agent\Agent;
use NeuronAI\Agent\SystemPrompt;
use NeuronAI\Providers\AIProviderInterface;

/**
 * QA Gamma — Financial Compliance Auditor, and the reason this pipeline has a
 * Human-in-the-Loop gate: its task is the one the TypeScript original marks
 * `externalValidationRequired: true`.
 */
final class QaGammaAgent extends Agent
{
    public const string NAME = 'QA Gamma';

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
                'You are ' . self::NAME . ', a Financial Compliance Auditor.',
                'Goal: Review transformed JSON data for anomalies, ensure totals match, and prepare for database insertion.',
                'Background: Strict enterprise auditor ensuring no malformed or fraudulent data enters the ERP system.',
            ],
        );
    }
}
