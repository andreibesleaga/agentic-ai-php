<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Integration;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskStatus;
use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Ch08\MultiAgentEtl\PipelineResult;
use AgenticAi\Tests\Ch08\MultiAgentEtl\Support\PipelineHarness;

use function array_sum;
use function json_decode;

use PHPUnit\Framework\TestCase;

use function round;

require_once __DIR__ . '/../Support/PipelineHarness.php';

/**
 * The acceptance test the TypeScript original asks for in QA Gamma's prompt:
 * "Verify that the Grand Total matches the mathematical sum of the line items."
 *
 * Offline it must pass every single time — that is the whole point of a
 * fixture-parsing stand-in rather than a canned string.
 */
final class ReconciliationTest extends TestCase
{
    private PipelineResult $result;

    /** @var array<string, mixed> */
    private array $payload;

    protected function setUp(): void
    {
        $this->result = (new PipelineHarness())->pipeline()->run();
        $payload = json_decode($this->result->payload(), true);
        self::assertIsArray($payload);
        $this->payload = $payload;
    }

    public function testTheGrandTotalEqualsTheSumOfTheLineItems(): void
    {
        $lineItems = $this->payload['line_items'];
        self::assertIsArray($lineItems);

        $sum = round(array_sum(array_column($lineItems, 'total')), 2);

        self::assertSame($sum, $this->payload['grand_total']);
        self::assertSame(1500.0, $sum);
    }

    public function testTheAuditorStampsThePayloadItApproved(): void
    {
        self::assertSame('APPROVED', $this->payload['audit']['status']);
        self::assertTrue($this->payload['audit']['grand_total_matches']);
    }

    public function testEveryInvoicePriceMatchedTheHistoricalApprovedPrice(): void
    {
        foreach ($this->payload['line_items'] as $item) {
            self::assertTrue($item['price_matches_history'], "{$item['description']} did not reconcile");
            self::assertSame($item['unit_price'], $item['approved_unit_price']);
        }
    }

    public function testTheDataWasCleansedTheWayTheTaskAsked(): void
    {
        // Currency symbols stripped, dates already ISO 8601, currency named once.
        self::assertSame('USD', $this->payload['currency']);
        self::assertSame('2026-03-30', $this->payload['invoice_date']);
        self::assertIsFloat($this->payload['grand_total']);
    }

    public function testTheBoardEndsWithEveryCardDoneAndTheWorkflowFinished(): void
    {
        self::assertSame(WorkflowStatus::FINISHED, $this->result->status());
        self::assertCount(4, $this->result->board->getTasksByStatus(TaskStatus::DONE));
        self::assertSame(0, $this->result->exitCode());
    }

    public function testThePayloadIsTheLastCardsResult(): void
    {
        self::assertSame(
            $this->result->board->card(TaskId::TASK4)->result,
            $this->result->payload()
        );
    }

    public function testTheRunProducedNoError(): void
    {
        self::assertNull($this->result->error);
    }
}
