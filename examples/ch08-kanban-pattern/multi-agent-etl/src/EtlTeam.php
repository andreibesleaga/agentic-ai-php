<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl;

use AgenticAi\Ch08\MultiAgentEtl\Agents\ExtractionAlphaAgent;
use AgenticAi\Ch08\MultiAgentEtl\Agents\ExtractionBetaAgent;
use AgenticAi\Ch08\MultiAgentEtl\Agents\QaGammaAgent;
use AgenticAi\Ch08\MultiAgentEtl\Agents\TransformDeltaAgent;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Llm\ProviderFactory;
use AgenticAi\Ch08\MultiAgentEtl\Tools\ReadInvoiceTool;
use AgenticAi\Ch08\MultiAgentEtl\Tools\ReadPricingTool;
use NeuronAI\Agent\AgentInterface;

/**
 * The four specialists, wired to their models and their tools.
 *
 * KaibanJS calls this collection a `Team`; NeuronAI has no such container — an
 * agent is just an object you hand to a node — so the "team" is this factory. It
 * is also where the model split of the TypeScript original survives: Alpha and
 * Beta on `gpt-4o-mini`, Delta and Gamma on `gpt-4o`, decided by
 * {@see ProviderFactory::modelFor()}.
 */
final readonly class EtlTeam
{
    public const string INVOICE_FIXTURE = 'invoice.txt';

    public const string PRICING_FIXTURE = 'historical_pricing.csv';

    public function __construct(
        private ProviderFactory $providers,
        private string $samplesDir,
    ) {
    }

    public function extractionAlpha(): AgentInterface
    {
        return new ExtractionAlphaAgent(
            $this->providers->providerFor(TaskId::TASK1),
            new ReadInvoiceTool($this->samplesDir . '/' . self::INVOICE_FIXTURE),
        );
    }

    public function extractionBeta(): AgentInterface
    {
        return new ExtractionBetaAgent(
            $this->providers->providerFor(TaskId::TASK2),
            new ReadPricingTool($this->samplesDir . '/' . self::PRICING_FIXTURE),
        );
    }

    public function transformDelta(): AgentInterface
    {
        return new TransformDeltaAgent($this->providers->providerFor(TaskId::TASK3));
    }

    public function qaGamma(): AgentInterface
    {
        return new QaGammaAgent($this->providers->providerFor(TaskId::TASK4));
    }
}
