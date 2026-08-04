<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Integration;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\EtlPipeline;
use AgenticAi\Ch08\MultiAgentEtl\Llm\FixtureProvider;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\BoardState;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\Events\InvoiceExtracted;
use AgenticAi\Tests\Ch08\MultiAgentEtl\Support\PipelineHarness;
use NeuronAI\Testing\RequestRecord;
use NeuronAI\Workflow\Events\StartEvent;
use NeuronAI\Workflow\WorkflowState;
use PHPUnit\Framework\TestCase;

use function str_contains;

require_once __DIR__ . '/../Support/PipelineHarness.php';

/**
 * One card of work, in isolation: Extraction Alpha calls its tool, answers, and
 * the card moves TODO → DONE.
 *
 * The assertions use NeuronAI's own test doubles (`assertCallCount`,
 * `assertToolsConfigured`, `assertSent`) against the provider the pipeline used.
 */
final class ExtractionNodeTest extends TestCase
{
    private PipelineHarness $harness;

    private WorkflowState $state;

    protected function setUp(): void
    {
        $this->harness = new PipelineHarness();
        $this->state = BoardState::initial(EtlPipeline::freshBoard());
    }

    private function runInvoiceNode(): InvoiceExtracted
    {
        $node = $this->harness->workflows->nodes()[0];

        return $node(new StartEvent(), $this->state);
    }

    public function testItMovesTheCardToDoneAndRecordsTheAgentsAnswer(): void
    {
        $this->runInvoiceNode();

        $card = BoardState::read($this->state)->card(TaskId::TASK1);

        self::assertSame(TaskStatus::DONE, $card->status);
        self::assertStringContainsString('Vendor: Acme Corp', $card->result);
    }

    public function testItEmitsTheEventThatRoutesToTheNextCard(): void
    {
        self::assertInstanceOf(InvoiceExtracted::class, $this->runInvoiceNode());
    }

    public function testTheAgentIsGivenItsInvoiceTool(): void
    {
        $this->runInvoiceNode();

        $provider = $this->harness->providers->providerFor(TaskId::TASK1);
        self::assertInstanceOf(FixtureProvider::class, $provider);
        $provider->assertToolsConfigured(['read_invoice']);
    }

    public function testTheModelIsCalledTwiceBecauseItCallsItsToolFirst(): void
    {
        $this->runInvoiceNode();

        $provider = $this->harness->providers->providerFor(TaskId::TASK1);
        self::assertInstanceOf(FixtureProvider::class, $provider);
        // Call 1 asks for the tool; call 2 answers with the tool result in hand —
        // the same two-turn shape a live model produces.
        $provider->assertCallCount(2);
    }

    public function testThePromptCarriesThePersonaAndTheExpectedOutput(): void
    {
        $this->runInvoiceNode();

        $provider = $this->harness->providers->providerFor(TaskId::TASK1);
        self::assertInstanceOf(FixtureProvider::class, $provider);
        $provider->assertSent(static fn (RequestRecord $record): bool => str_contains(
            (string) $record->systemPrompt,
            'You are Extraction Alpha, a Senior Document Parsing Specialist.'
        ));
        $provider->assertSent(static fn (RequestRecord $record): bool => str_contains(
            (string) $record->messages[0]->getContent(),
            'Expected output: A detailed text summary of all extracted invoice data.'
        ));
    }
}
