<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Support\OrderStatus;
use App\Domain\Support\RefundPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryOrderRepository;

final class RefundPolicyTest extends TestCase
{
    #[Test]
    public function a_delivered_order_refunds_in_full(): void
    {
        $order = InMemoryOrderRepository::order(1, 'CLT-001', 'LAP-PRO-15', 'ProBook Laptop 15"', '2025-01-15', 129999);

        $eligibility = (new RefundPolicy())->evaluate($order, 1);

        self::assertTrue($eligibility->eligible);
        self::assertSame(129999, $eligibility->refundCents);
        self::assertSame('$1299.99', $eligibility->formattedRefund());
        self::assertSame(RefundPolicy::ELIGIBLE_REASON, $eligibility->reason);
    }

    #[Test]
    public function a_returned_order_refunds_nothing_and_says_why(): void
    {
        $order = InMemoryOrderRepository::order(
            16,
            'CLT-002',
            'ACC-CASE-P',
            'Phone Case Pro',
            '2025-10-05',
            3999,
            OrderStatus::Returned,
        );

        $eligibility = (new RefundPolicy())->evaluate($order, 16);

        self::assertFalse($eligibility->eligible);
        self::assertSame(0, $eligibility->refundCents);
        self::assertSame("Order status 'returned' — not eligible", $eligibility->reason);
    }

    #[Test]
    public function an_unknown_order_is_reported_as_not_found_rather_than_crashing(): void
    {
        $eligibility = (new RefundPolicy())->evaluate(null, 999);

        self::assertFalse($eligibility->eligible);
        self::assertSame(999, $eligibility->orderId);
        self::assertSame(RefundPolicy::NOT_FOUND_REASON, $eligibility->reason);
        self::assertSame('', $eligibility->productName);
    }
}
