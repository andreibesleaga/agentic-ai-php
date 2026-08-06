<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Llm;

use function abs;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;

use function implode;
use function is_array;
use function is_numeric;
use function json_decode;
use function json_encode;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;

use function preg_match;
use function preg_match_all;

use const PREG_SET_ORDER;

use function round;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use function trim;

/**
 * The deterministic offline stand-in for four LLM calls.
 *
 * It does not pretend to be a model. It *parses the fixtures out of the very
 * prompt a real model would have read* — the invoice text and the pricing CSV
 * arrive in the prompt as tool results, exactly as they would for GPT-4o — and
 * emits the shape that task expects. That is what makes the reconciliation
 * assertion (grand total == sum of the line items) deterministic, and it is why
 * the whole pipeline runs green with no key and no network.
 *
 * It demonstrates board mechanics, not extraction quality. See the README.
 */
final readonly class FixtureScript
{
    /** `- Super Widget (Qty: 10, Unit Price: $50.00, Total: $500.00)` in samples/invoice.txt. */
    private const string RAW_ITEM = '/^-\s*(?P<description>[^(]+?)\s*\(Qty:\s*(?P<quantity>\d+),\s*'
        . 'Unit Price:\s*\$(?P<unit_price>\d+\.\d{2}),\s*Total:\s*\$(?P<total>\d+\.\d{2})\)/m';

    /** `Acme Corp,Super Widget,50.00` in samples/historical_pricing.csv (the header row does not match). */
    private const string CSV_ROW = '/^(?P<vendor>[^,\n]+),(?P<item>[^,\n]+),(?P<price>\d+\.\d{2})\s*$/m';

    /** The labelled line shape task 1 emits and task 3 reads back. */
    private const string SUMMARY_ITEM = '/^-\s*item:\s*(?P<description>[^|]+?)\s*\|\s*qty:\s*(?P<quantity>\d+)\s*\|\s*'
        . 'unit_price:\s*\$(?P<unit_price>\d+\.\d{2})\s*\|\s*total:\s*\$(?P<total>\d+\.\d{2})/m';

    /** The labelled line shape task 2 emits and task 3 reads back. */
    private const string PRICING_ROW = '/^-\s*vendor:\s*(?P<vendor>[^|]+?)\s*\|\s*item:\s*(?P<item>[^|]+?)\s*\|\s*'
        . 'approved_unit_price:\s*(?P<price>\d+\.\d{2})/m';

    /** Money compares to the cent; anything closer is the same number. */
    private const float CENT = 0.01;

    public function respond(TaskId $task, string $prompt): string
    {
        return match ($task) {
            TaskId::TASK1 => $this->extractInvoice($prompt),
            TaskId::TASK2 => $this->extractPricing($prompt),
            TaskId::TASK3 => $this->transform($prompt),
            TaskId::TASK4 => $this->audit($prompt),
        };
    }

    /**
     * Task 1 — Extraction Alpha reads the invoice out of its tool result and writes
     * the text summary the task's `expectedOutput` asks for.
     */
    private function extractInvoice(string $prompt): string
    {
        $lines = [
            'Vendor: ' . $this->labelledField($prompt, 'Vendor Name'),
            'Address: ' . $this->labelledField($prompt, 'Address'),
            'Invoice Date: ' . $this->labelledField($prompt, 'Invoice Date'),
            'Grand Total: ' . $this->labelledField($prompt, 'Grand Total'),
            'Line Items:',
        ];

        foreach ($this->matches(self::RAW_ITEM, $prompt) as $item) {
            $lines[] = "- item: {$item['description']} | qty: {$item['quantity']}"
                . " | unit_price: \${$item['unit_price']} | total: \${$item['total']}";
        }

        return implode("\n", $lines);
    }

    /**
     * Task 2 — Extraction Beta reads the pricing CSV and lists the approved unit
     * prices. It has no view of task 1, so it returns every vendor's rows and lets
     * the transformation task match on item name.
     */
    private function extractPricing(string $prompt): string
    {
        $lines = ['Approved pricing records:'];

        foreach ($this->matches(self::CSV_ROW, $prompt) as $row) {
            $lines[] = "- vendor: {$row['vendor']} | item: {$row['item']}"
                . " | approved_unit_price: {$row['price']}";
        }

        return implode("\n", $lines);
    }

    /**
     * Task 3 — Transform Delta reconciles the two extractions into one JSON object:
     * currency symbols stripped, every line item annotated with the historically
     * approved unit price and whether it matches.
     */
    private function transform(string $prompt): string
    {
        $approved = [];
        foreach ($this->matches(self::PRICING_ROW, $prompt) as $row) {
            $approved[$row['item']] = $this->money($row['price']);
        }

        $lineItems = [];
        foreach ($this->matches(self::SUMMARY_ITEM, $prompt) as $item) {
            $unitPrice = $this->money($item['unit_price']);
            $lineItems[] = [
                'description' => $item['description'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => $unitPrice,
                'total' => $this->money($item['total']),
                'approved_unit_price' => $approved[$item['description']] ?? null,
                'price_matches_history' => ($approved[$item['description']] ?? null) === $unitPrice,
            ];
        }

        return $this->encode([
            'vendor' => $this->labelledField($prompt, 'Vendor'),
            'address' => $this->labelledField($prompt, 'Address'),
            'invoice_date' => $this->labelledField($prompt, 'Invoice Date'),
            'currency' => 'USD',
            'line_items' => $lineItems,
            'grand_total' => $this->money($this->labelledField($prompt, 'Grand Total')),
        ]);
    }

    /**
     * Task 4 — QA Gamma re-does the arithmetic. The TypeScript prompt says "If it
     * passes, output the final approved JSON payload", so a mismatch deliberately
     * produces NO payload — which the CLI turns into a non-zero exit.
     */
    private function audit(string $prompt): string
    {
        $payload = $this->firstJsonObject($prompt);
        if ($payload === null || !is_array($payload['line_items'] ?? null)) {
            return '';
        }

        $lineItemSum = round($this->sumTotals($payload['line_items']), 2);
        if (abs($lineItemSum - $this->toFloat($payload['grand_total'] ?? 0)) >= self::CENT) {
            return '';
        }

        $payload['audit'] = [
            'status' => 'APPROVED',
            'line_item_sum' => $lineItemSum,
            'grand_total_matches' => true,
        ];

        return $this->encode($payload);
    }

    /**
     * @param array<array-key, mixed> $lineItems
     */
    private function sumTotals(array $lineItems): float
    {
        $sum = 0.0;
        foreach ($lineItems as $item) {
            $sum += is_array($item) ? $this->toFloat($item['total'] ?? 0) : 0.0;
        }

        return $sum;
    }

    /**
     * Read a `Label: value` field out of a prompt, up to the end of its line.
     *
     * Not anchored to the start of a line: an interpolated `{taskResult:taskN}`
     * lands mid-sentence, so the first field of a quoted result is never at
     * column 0. The `\b` and the colon keep `Vendor:` from matching `Vendor Name:`.
     */
    private function labelledField(string $text, string $label): string
    {
        return preg_match('/\b' . $label . ':\s*(.+)$/m', $text, $match) === 1
            ? trim($match[1])
            : '';
    }

    /** `$1500.00` -> `1500.0` — currency-symbol stripping is one of task 3's three jobs. */
    private function money(string $text): float
    {
        $clean = trim(str_replace(['$', ','], '', $text));

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    /**
     * @return list<array<string, string>>
     */
    private function matches(string $pattern, string $subject): array
    {
        preg_match_all($pattern, $subject, $matches, PREG_SET_ORDER);

        /** @var list<array<string, string>> $matches */
        return $matches;
    }

    /**
     * Pull the first JSON object out of a prompt, tolerating the prose around it.
     *
     * The payload arrives interpolated into a sentence ("Review the final JSON
     * output: {...}. Verify that..."), so the object's closing brace is not the
     * last character of the string. A depth counter finds it in one pass.
     *
     * @return array<string, mixed>|null
     */
    private function firstJsonObject(string $text): ?array
    {
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }

        $depth = 0;
        $length = strlen($text);
        for ($index = $start; $index < $length; $index++) {
            $depth += $this->braceDelta($text[$index]);
            if ($depth > 0 || $text[$index] !== '}') {
                continue;
            }

            $decoded = json_decode(substr($text, $start, $index - $start + 1), true);

            /** @var array<string, mixed>|null $decoded */
            return is_array($decoded) ? $decoded : null;
        }

        return null;
    }

    private function braceDelta(string $char): int
    {
        return match ($char) {
            '{' => 1,
            '}' => -1,
            default => 0,
        };
    }

    private function toFloat(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
    }
}
