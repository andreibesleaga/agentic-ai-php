<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Application\Support\ToolCall;
use App\Domain\Support\CustomerId;
use App\Domain\Support\InvalidCustomerId;
use App\Domain\Support\Order;
use App\Domain\Support\OrderRepository;
use App\Domain\Support\RefundPolicy;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * The one tool the specialist agents may call: "what has this customer bought,
 * and is the latest one refundable?"
 *
 * It is the TypeScript original's `lookup_order` + `check_refund_eligibility`
 * MCP tools, collapsed into a single call over the SQLite `orders` table. The
 * MCP transport itself is a Chapter 12 lesson and is not ported here.
 *
 * Note what it does NOT do: it never decides. It reports facts, and the
 * eligibility line it prints comes from {@see RefundPolicy}, the same pure
 * domain service the offline billing worker uses. A model reading this output
 * and a keyless run therefore see the same truth.
 */
final readonly class OrderLookupTool implements Tool
{
    public const string NAME = ToolCall::LOOKUP_ORDER;

    public const string NO_ORDERS = 'This customer has no orders on file.';

    public function __construct(
        private OrderRepository $orders,
        private RefundPolicy $policy,
    ) {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Looks up every order belonging to a customer, oldest first, and reports whether '
            .'the most recent one is eligible for a refund. Never invent an order or an amount: '
            .'if it is not in this output, it does not exist.';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'client_id' => $schema->string()
                ->description('The customer id, in the form CLT-001.')
                ->required(),
        ];
    }

    public function handle(Request $request): string
    {
        $raw = $request['client_id'];

        try {
            $customerId = CustomerId::fromString(is_string($raw) ? $raw : '');
        } catch (InvalidCustomerId $e) {
            // In-band tool error: the model can correct itself and retry, which
            // it cannot do if the exception escapes and kills the run.
            return $e->getMessage();
        }

        $orders = $this->orders->forCustomer($customerId);

        if ($orders === []) {
            return self::NO_ORDERS;
        }

        return implode("\n", [...array_map($this->describe(...), $orders), $this->eligibilityLine($orders)]);
    }

    private function describe(Order $order): string
    {
        return sprintf(
            'Order #%d: %s (%s), ordered %s, %s, status %s.',
            $order->id,
            $order->productName,
            $order->sku,
            $order->orderDate,
            $order->formattedAmount(),
            $order->status->value,
        );
    }

    /**
     * @param  non-empty-list<Order>  $orders
     */
    private function eligibilityLine(array $orders): string
    {
        $latest = $orders[count($orders) - 1];
        $eligibility = $this->policy->evaluate($latest, $latest->id);

        return sprintf(
            'Most recent order #%d refund eligibility: %s (refundable amount %s).',
            $latest->id,
            $eligibility->reason,
            $eligibility->formattedRefund(),
        );
    }
}
