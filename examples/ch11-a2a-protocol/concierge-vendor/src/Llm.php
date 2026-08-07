<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

/**
 * Port of `src/llm.ts` — the canonical offline-fallback seam (§7.1).
 *
 * Three arms, all reachable in tests without a key:
 *  1. no `OPENROUTER_API_KEY`  → {@see templateSummary()}, no network at all;
 *  2. key present             → the model writes the sentence;
 *  3. key present, call fails → the *same* deterministic template, never an error.
 *
 * Only the Artifact's `text` Part changes between arms. The Task, the frame
 * sequence and the structured `data` Part are identical either way — which is
 * the entire reason the seam exists.
 */
final readonly class Llm
{
    public function __construct(private ?ChatCompleter $completer = null)
    {
    }

    /** Arm 1 is chosen here: no key means no completer, hence no network. */
    public static function fromEnvironment(): self
    {
        $apiKey = getenv('OPENROUTER_API_KEY');
        if ($apiKey === false || $apiKey === '') {
            return new self();
        }

        $model = getenv('OPENROUTER_MODEL');

        return new self(new OpenRouterCompleter(
            $apiKey,
            $model === false || $model === '' ? OpenRouterCompleter::DEFAULT_MODEL : $model,
        ));
    }

    /** The deterministic sentence — string literal verbatim from llm.ts. */
    public static function templateSummary(InventoryFacts $facts): string
    {
        return "Stock for {$facts->productId}: {$facts->inStock} units, "
            . "{$facts->leadTimeDays}-day lead time.";
    }

    public function summarizeInventory(InventoryFacts $facts): string
    {
        if ($this->completer === null) {
            return self::templateSummary($facts);
        }

        try {
            $text = trim($this->completer->complete(self::promptFor($facts)));
        } catch (\Throwable) {
            // DELIBERATE broad catch — arm 3 of the invariant. A dead key, a
            // rate limit, a proxy or a malformed provider response must degrade
            // to the offline sentence, never crash the Vendor and never leak
            // provider error text into an Artifact that goes on the wire.
            return self::templateSummary($facts);
        }

        return $text === '' ? self::templateSummary($facts) : $text;
    }

    /** Prompt text verbatim from llm.ts — it is printed in the book. */
    private static function promptFor(InventoryFacts $facts): string
    {
        return "Write one short sentence reporting inventory for product {$facts->productId}: "
            . "{$facts->inStock} units in stock, {$facts->leadTimeDays}-day lead time. "
            . 'Tone: matter-of-fact supply-chain agent. No preamble, no quotes.';
    }
}
