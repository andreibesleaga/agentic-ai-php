<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use A2A\Models\DataPart;

/**
 * The structured facts a Vendor inventory lookup produces.
 *
 * Port of the `InventoryFacts` interface in `src/llm.ts` plus the literal
 * numbers `runInventoryExecutor()` hard-codes in `src/vendor.ts`. Production
 * would query a database or an MCP tool here; the point of the chapter is the
 * wire format around this object, not the lookup itself.
 */
final readonly class InventoryFacts
{
    /** Deterministic stand-in for a real stock level (verbatim from vendor.ts). */
    public const int IN_STOCK = 42;

    /** Deterministic stand-in for a real lead time (verbatim from vendor.ts). */
    public const int LEAD_TIME_DAYS = 3;

    /** What vendor.ts reports when the request carries no `productId`. */
    public const string UNKNOWN_PRODUCT_ID = 'UNKNOWN';

    public function __construct(
        public string $productId,
        public int $inStock,
        public int $leadTimeDays,
    ) {
    }

    public static function forProduct(string $productId): self
    {
        return new self($productId, self::IN_STOCK, self::LEAD_TIME_DAYS);
    }

    /**
     * Reads `productId` out of the first `data` Part, exactly as vendor.ts does
     * (`message.parts.find(p => p.kind === "data")`), falling back to UNKNOWN.
     *
     * @param array<mixed> $parts Parts as the SDK hydrated them; anything that
     *                            is not a DataPart is skipped
     */
    public static function fromParts(array $parts): self
    {
        foreach ($parts as $part) {
            if (!$part instanceof DataPart) {
                continue;
            }

            $productId = $part->getData()['productId'] ?? null;

            return self::forProduct(is_string($productId) ? $productId : self::UNKNOWN_PRODUCT_ID);
        }

        return self::forProduct(self::UNKNOWN_PRODUCT_ID);
    }

    /** @return array{productId: string, inStock: int, leadTimeDays: int} */
    public function toArray(): array
    {
        return [
            'productId' => $this->productId,
            'inStock' => $this->inStock,
            'leadTimeDays' => $this->leadTimeDays,
        ];
    }
}
