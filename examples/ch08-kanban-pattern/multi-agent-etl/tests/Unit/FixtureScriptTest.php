<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\Unit;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;
use AgenticAi\Ch08\MultiAgentEtl\Llm\FixtureScript;

use function file_get_contents;
use function json_decode;

use PHPUnit\Framework\TestCase;

use function str_replace;

/**
 * The offline stand-in for the four model calls. These tests pin the *contract*
 * between the four tasks — task 3 can only reconcile what tasks 1 and 2 emit —
 * because that contract is what makes the keyless run deterministic.
 */
final class FixtureScriptTest extends TestCase
{
    private const string SAMPLES = __DIR__ . '/../../samples';

    private FixtureScript $script;

    protected function setUp(): void
    {
        $this->script = new FixtureScript();
    }

    private function invoice(): string
    {
        return (string) file_get_contents(self::SAMPLES . '/invoice.txt');
    }

    private function pricing(): string
    {
        return (string) file_get_contents(self::SAMPLES . '/historical_pricing.csv');
    }

    public function testItSummarisesTheInvoiceFixtureIntoLabelledLines(): void
    {
        $summary = $this->script->respond(TaskId::TASK1, $this->invoice());

        self::assertStringContainsString('Vendor: Acme Corp', $summary);
        self::assertStringContainsString('Invoice Date: 2026-03-30', $summary);
        self::assertStringContainsString(
            '- item: Super Widget | qty: 10 | unit_price: $50.00 | total: $500.00',
            $summary
        );
    }

    public function testItListsEveryApprovedPriceRowAndSkipsTheCsvHeader(): void
    {
        $rows = $this->script->respond(TaskId::TASK2, $this->pricing());

        self::assertStringContainsString('- vendor: Acme Corp | item: Mega Cog | approved_unit_price: 250.00', $rows);
        self::assertStringNotContainsString('Approved_Unit_Price', $rows);
    }

    public function testTransformationReconcilesInvoicePricesAgainstHistory(): void
    {
        $payload = json_decode($this->script->respond(TaskId::TASK3, $this->transformPrompt()), true);

        self::assertIsArray($payload);
        self::assertSame('Acme Corp', $payload['vendor']);
        self::assertSame('USD', $payload['currency']);
        self::assertCount(3, $payload['line_items']);
        self::assertTrue($payload['line_items'][0]['price_matches_history']);
    }

    public function testTransformationStripsCurrencySymbolsFromTheGrandTotal(): void
    {
        $payload = json_decode($this->script->respond(TaskId::TASK3, $this->transformPrompt()), true);

        self::assertIsArray($payload);
        self::assertSame(1500.0, $payload['grand_total']);
    }

    public function testTheAuditApprovesAPayloadWhoseTotalsAgree(): void
    {
        $audited = json_decode($this->script->respond(TaskId::TASK4, $this->auditPrompt()), true);

        self::assertIsArray($audited);
        self::assertSame('APPROVED', $audited['audit']['status']);
        self::assertSame(1500.0, $audited['audit']['line_item_sum']);
    }

    public function testTheAuditRefusesToEmitAPayloadWhenTheTotalsDisagree(): void
    {
        // The TypeScript prompt says "If it passes, output the final approved JSON
        // payload" — so a mismatch produces nothing, which the CLI turns into exit 1.
        $tampered = str_replace('"grand_total": 1500.0', '"grand_total": 1600.0', $this->auditPrompt());

        self::assertSame('', $this->script->respond(TaskId::TASK4, $tampered));
    }

    /** The prompt Transform Delta sees: both extractions, interpolated. */
    private function transformPrompt(): string
    {
        return 'Take the raw PDF data: ' . $this->script->respond(TaskId::TASK1, $this->invoice())
            . ' and the XLS pricing data: ' . $this->script->respond(TaskId::TASK2, $this->pricing())
            . "\n    3. Structure the final reconciled data EXACTLY as a valid JSON object.";
    }

    /** The prompt QA Gamma sees: the reconciled JSON, quoted mid-sentence. */
    private function auditPrompt(): string
    {
        return 'Review the final JSON output: '
            . $this->script->respond(TaskId::TASK3, $this->transformPrompt())
            . '. Verify that the Grand Total matches the mathematical sum of the line items.';
    }
}
