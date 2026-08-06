<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The `check_refund_eligibility` tool's return contract, field for field.
 */
final readonly class RefundEligibility
{
    public function __construct(
        public int $orderId,
        public bool $eligible,
        public int $refundCents,
        public string $reason,
        public string $productName,
    ) {
    }

    public function formattedRefund(): string
    {
        return Order::formatCents($this->refundCents);
    }
}
