<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use A2A\Models\DataPart;
use AgenticAi\Ch11\ConciergeVendor\ChatCompleter;
use AgenticAi\Ch11\ConciergeVendor\InventoryFacts;
use AgenticAi\Ch11\ConciergeVendor\Llm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The three arms of the offline-fallback invariant (§7.1), all keyless.
 *
 * `src/test.ts` only checks the offline arm indirectly, from the artifact text;
 * the failure arm has no TypeScript counterpart because `llm.ts` has no seam to
 * inject a failure into.
 */
#[CoversClass(Llm::class)]
#[CoversClass(InventoryFacts::class)]
final class LlmTest extends TestCase
{
    private const string EXPECTED_TEMPLATE = 'Stock for SKU-42: 42 units, 3-day lead time.';

    /** One configurable stub: it records the prompt, then replies or throws. */
    private static function completer(string $reply = 'ok', ?\Throwable $failure = null): ChatCompleter
    {
        return new class ($reply, $failure) implements ChatCompleter {
            public ?string $seen = null;

            public function __construct(
                private readonly string $reply,
                private readonly ?\Throwable $failure,
            ) {
            }

            public function complete(string $prompt): string
            {
                $this->seen = $prompt;
                if ($this->failure !== null) {
                    throw $this->failure;
                }

                return $this->reply;
            }
        };
    }

    public function test_it_returns_the_deterministic_template_when_no_completer_is_configured(): void
    {
        $summary = (new Llm())->summarizeInventory(InventoryFacts::forProduct('SKU-42'));

        self::assertSame(self::EXPECTED_TEMPLATE, $summary);
    }

    public function test_it_returns_the_model_text_when_a_completer_is_configured(): void
    {
        $llm = new Llm(self::completer("  SKU-42 has 42 units on hand with a 3-day lead time.\n"));

        $summary = $llm->summarizeInventory(InventoryFacts::forProduct('SKU-42'));

        self::assertSame('SKU-42 has 42 units on hand with a 3-day lead time.', $summary);
    }

    public function test_it_falls_back_to_the_template_when_the_live_call_throws(): void
    {
        $failure = new \RuntimeException('401 Unauthorized: invalid api key sk-or-v1-XXXX');
        $llm = new Llm(self::completer('unreachable', $failure));

        $summary = $llm->summarizeInventory(InventoryFacts::forProduct('SKU-42'));

        self::assertSame(self::EXPECTED_TEMPLATE, $summary);
        self::assertStringNotContainsString('sk-or-v1', $summary);
    }

    public function test_it_falls_back_to_the_template_when_the_model_returns_nothing(): void
    {
        $llm = new Llm(self::completer("   \n"));

        self::assertSame(
            self::EXPECTED_TEMPLATE,
            $llm->summarizeInventory(InventoryFacts::forProduct('SKU-42')),
        );
    }

    public function test_the_prompt_carries_the_facts_and_the_tone_instruction(): void
    {
        $spy = self::completer();

        (new Llm($spy))->summarizeInventory(InventoryFacts::forProduct('SKU-42'));

        self::assertSame(
            'Write one short sentence reporting inventory for product SKU-42: '
            . '42 units in stock, 3-day lead time. '
            . 'Tone: matter-of-fact supply-chain agent. No preamble, no quotes.',
            $spy->seen,
        );
    }

    public function test_the_template_reflects_whatever_facts_it_is_given(): void
    {
        self::assertSame(
            'Stock for WIDGET-7: 42 units, 3-day lead time.',
            Llm::templateSummary(InventoryFacts::forProduct('WIDGET-7')),
        );
    }

    public function test_a_keyless_environment_produces_an_offline_llm(): void
    {
        $previous = getenv('OPENROUTER_API_KEY');
        putenv('OPENROUTER_API_KEY');

        try {
            $summary = Llm::fromEnvironment()->summarizeInventory(InventoryFacts::forProduct('SKU-42'));
        } finally {
            if (is_string($previous)) {
                putenv('OPENROUTER_API_KEY=' . $previous);
            }
        }

        self::assertSame(self::EXPECTED_TEMPLATE, $summary);
    }

    public function test_a_data_part_without_a_product_id_reports_an_unknown_product(): void
    {
        $facts = InventoryFacts::fromParts([new DataPart(['sku' => 'SKU-42'])]);

        self::assertSame(InventoryFacts::UNKNOWN_PRODUCT_ID, $facts->productId);
        self::assertSame(42, $facts->inStock);
        self::assertSame(3, $facts->leadTimeDays);
    }
}
