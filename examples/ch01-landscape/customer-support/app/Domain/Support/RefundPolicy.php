<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The refund rule as a pure domain service: no repository, no clock, no config.
 *
 * The TypeScript rule, verbatim: only a delivered order refunds, and it refunds
 * in full. Keeping it here — rather than inside the billing worker — is what
 * lets the same decision be asserted in a unit test and reused by the
 * `order_lookup` tool the live agent calls.
 */
final class RefundPolicy
{
    public const string ELIGIBLE_REASON = 'Order delivered — eligible for full refund';

    public const string NOT_FOUND_REASON = 'Order not found';

    public const OrderStatus REFUNDABLE_STATUS = OrderStatus::Delivered;

    public function evaluate(?Order $order, int $orderId): RefundEligibility
    {
        if ($order === null) {
            return new RefundEligibility($orderId, false, 0, self::NOT_FOUND_REASON, '');
        }

        $eligible = $order->status === self::REFUNDABLE_STATUS;

        return new RefundEligibility(
            $order->id,
            $eligible,
            $eligible ? $order->amountCents : 0,
            $eligible
                ? self::ELIGIBLE_REASON
                : sprintf("Order status '%s' — not eligible", $order->status->value),
            $order->productName,
        );
    }
}
