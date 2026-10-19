<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * One purchase — the entity the whole example turns on.
 *
 * Money is an integer number of cents, never a float: `1299.99` is not
 * representable in binary floating point and refunds are the one thing in this
 * example a reader might copy into something that matters. `formattedAmount()`
 * reproduces the TypeScript original's `$1299.99` output exactly.
 *
 * Denormalised on purpose: each order carries the SKU and product name the
 * TypeScript SQL JOIN used to add, because no worker here ever needs a product
 * that nobody bought.
 */
final readonly class Order
{
    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList") — the order record, field for field
     * with the TypeScript original's denormalised row; a value object is what the parameter
     * limit exists to encourage.
     */
    public function __construct(
        public int $id,
        public CustomerId $customerId,
        public string $sku,
        public string $productName,
        public string $orderDate,
        public int $amountCents,
        public OrderStatus $status,
    ) {
    }

    public function formattedAmount(): string
    {
        return self::formatCents($this->amountCents);
    }

    public static function formatCents(int $cents): string
    {
        return '$'.number_format($cents / 100, 2, '.', '');
    }

    /**
     * How many of this product's words the message mentions.
     *
     * The TypeScript worker asks the model for a `deviceSku` and looks the
     * warranty up with it. Offline that has to be a rule, and a rule a reader
     * can check beats a plausible guess.
     */
    public function mentionScore(string $normalisedMessage): int
    {
        $words = [...explode(' ', mb_strtolower($this->productName)), mb_strtolower($this->sku)];

        return count(array_filter(
            $words,
            static fn (string $word): bool => $word !== '' && str_contains($normalisedMessage, $word),
        ));
    }
}
