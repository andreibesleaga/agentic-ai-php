<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Agents;

use AgenticAi\Ch08\MultiAgentEtl\Tools\ReadInvoiceTool;
use NeuronAI\Agent\Agent;
use NeuronAI\Agent\SystemPrompt;
use NeuronAI\Providers\AIProviderInterface;

/**
 * Extraction Alpha — Senior Document Parsing Specialist.
 *
 * KaibanJS builds an agent from four strings (name, role, goal, background);
 * NeuronAI builds one from a `SystemPrompt` and a provider. The four strings are
 * copied verbatim from the TypeScript original and laid into the `background`
 * section, so the persona the model sees is the same one the book prints.
 */
final class ExtractionAlphaAgent extends Agent
{
    public const string NAME = 'Extraction Alpha';

    public function __construct(
        private readonly AIProviderInterface $aiProvider,
        private readonly ReadInvoiceTool $invoiceTool,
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
                'You are ' . self::NAME . ', a Senior Document Parsing Specialist.',
                'Goal: Accurately extract vendor entities, line items, and total costs from unstructured PDF invoices.',
                'Background: Expert in semantic search, financial document analysis, and handling unstructured data.',
            ],
        );
    }

    #[\Override]
    protected function tools(): array
    {
        return [$this->invoiceTool];
    }
}
