<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Tasks;

use AgenticAi\Ch08\MultiAgentEtl\Board\Board;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskCard;
use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;

use function array_map;

/**
 * The four tasks of the TypeScript original, transcribed.
 *
 * Titles, prompts and `expectedOutput` strings are copied verbatim from
 * `src/index.ts` — they are printed in the book, so the port must not "improve"
 * them. Two sentences differ, both because the data source changed from an HTTP
 * fetch to a local fixture (see the README's *Simplifications* section):
 * "the provided PDF file" became "the provided invoice document", and the XLS
 * task's hard-coded raw-GitHub URL became "the tabular pricing records".
 */
final readonly class EtlTasks
{
    /**
     * The board, left to right. Order is significant: it is both the execution
     * order and the order the ASCII board draws.
     *
     * @return list<TaskDefinition>
     */
    public static function all(): array
    {
        return [
            self::pdfExtraction(),
            self::xlsExtraction(),
            self::transformation(),
            self::validationAndLoad(),
        ];
    }

    /** The board as it looks before anything has run: four cards, all in TODO. */
    public static function board(): Board
    {
        return Board::fromCards(
            ...array_map(static fn (TaskDefinition $task): TaskCard => $task->toCard(), self::all())
        );
    }

    public static function pdfExtraction(): TaskDefinition
    {
        return new TaskDefinition(
            id: TaskId::TASK1,
            title: 'PDF Invoice Extraction',
            description: <<<'PROMPT'
                Access the provided invoice document using your tools. Extract the following information:
                    1. Vendor Name and Address
                    2. Invoice Date
                    3. All Line Items (Description, Quantity, Unit Price, Total)
                    4. Grand Total.
                    Ensure absolutely no financial data is missed.
                PROMPT,
            expectedOutput: 'A detailed text summary of all extracted invoice data.',
        );
    }

    public static function xlsExtraction(): TaskDefinition
    {
        return new TaskDefinition(
            id: TaskId::TASK2,
            title: 'XLS Procurement Record Extraction',
            description: <<<'PROMPT'
                Access the tabular pricing records using your tools. Retrieve the historical pricing
                    records for the vendor identified in the invoice. Return the standard approved pricing for the items.
                PROMPT,
            expectedOutput: 'A structured list of historical approved prices for the vendor.',
        );
    }

    public static function transformation(): TaskDefinition
    {
        return new TaskDefinition(
            id: TaskId::TASK3,
            title: 'Data Normalization and Reconciliation',
            description: <<<'PROMPT'
                Take the raw PDF data: {taskResult:task1} and the XLS pricing data: {taskResult:task2}.
                    1. Reconcile the data to ensure the invoice prices match the historical XLS prices.
                    2. Cleanse the data (remove currency symbols, format dates to ISO 8601).
                    3. Structure the final reconciled data EXACTLY as a valid JSON object.
                PROMPT,
            expectedOutput: 'A perfectly formatted, validated JSON string representing the reconciled invoice.',
        );
    }

    public static function validationAndLoad(): TaskDefinition
    {
        return new TaskDefinition(
            id: TaskId::TASK4,
            title: 'Compliance Review and ERP Load Preparation',
            description: <<<'PROMPT'
                Review the final JSON output: {taskResult:task3}. Verify that the Grand Total matches
                    the mathematical sum of the line items. If it passes, output the final approved JSON payload.
                PROMPT,
            expectedOutput: 'The final, audited JSON payload ready for ERP loading.',
            externalValidationRequired: true,
        );
    }
}
