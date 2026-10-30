<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\Approval;
use App\Domain\Support\Order;
use App\Domain\Support\OrderRepository;
use App\Domain\Support\Phraser;
use App\Domain\Support\RefundEligibility;
use App\Domain\Support\RefundPolicy;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;
use Psr\Clock\ClockInterface;

/**
 * Port of the TypeScript `billing.workflow.ts`: identify order → check
 * eligibility → hold for a human.
 *
 * Refunds are money leaving the company, so an eligible one never resolves
 * inside the agent — it becomes a persisted {@see Approval} row and the turn
 * ends "pending manager approval".
 */
final readonly class BillingWorker implements Worker
{
    public const string NAME = 'Billing Specialist';

    public const string NO_ORDERS_TEXT = "I couldn't find any orders on your account. "
        .'Please contact us with your purchase receipt for assistance.';

    public function __construct(
        private OrderRepository $orders,
        private RefundPolicy $policy,
        private Phraser $phraser,
        private ClockInterface $clock,
    ) {
    }

    public function domain(): SupportDomain
    {
        return SupportDomain::Billing;
    }

    public function handle(Ticket $ticket): WorkerReply
    {
        $found = $this->orders->forCustomer($ticket->customerId);
        $calls = [new ToolCall(
            ToolCall::LOOKUP_ORDER,
            ['client_id' => $ticket->customerId->value],
            sprintf('%d order(s)', count($found)),
        )];

        if ($found === []) {
            return new WorkerReply(self::NAME, self::NO_ORDERS_TEXT, $calls, ['No orders on file']);
        }

        // "my last order" — the repository already sorted by date.
        $order = $found[count($found) - 1];
        $eligibility = $this->policy->evaluate($order, $order->id);
        $calls[] = new ToolCall('check_refund_eligibility', ['order_id' => $order->id], $eligibility->reason);

        return $this->reply($ticket, $order, $eligibility, $calls);
    }

    /**
     * @param  list<ToolCall>  $calls
     */
    private function reply(Ticket $ticket, Order $order, RefundEligibility $eligibility, array $calls): WorkerReply
    {
        [$template, $actions] = $this->wording($order, $eligibility);

        $facts = sprintf(
            "Customer message: \"%s\"\nOrder #%d (%s), %s, status '%s'.\nRefund eligibility: %s.",
            $ticket->message,
            $order->id,
            $order->productName,
            $order->formattedAmount(),
            $order->status->value,
            $eligibility->reason,
        );

        return new WorkerReply(
            agentName: self::NAME,
            text: $this->phraser->phrase($this->domain(), $facts) ?? $template,
            toolCalls: $calls,
            actionsTaken: $actions,
            approval: $eligibility->eligible ? $this->approvalFor($ticket, $eligibility) : null,
        );
    }

    /**
     * The customer-facing sentence and the audit trail for one eligibility
     * result — the TypeScript worker's two final-message branches and its
     * `actionsTaken` list, kept out of `handle()` so the pipeline stays legible.
     *
     * @return array{string, list<string>}
     */
    private function wording(Order $order, RefundEligibility $eligibility): array
    {
        if ($eligibility->eligible) {
            return [
                sprintf(
                    'Your refund of %s for order #%d is pending manager approval.',
                    $eligibility->formattedRefund(),
                    $order->id,
                ),
                [sprintf('Identified order #%d', $order->id), 'Eligibility: Yes', 'Pending manager approval'],
            ];
        }

        return [
            sprintf(
                'Unfortunately, your order #%d is not eligible for a refund: %s',
                $order->id,
                $eligibility->reason,
            ),
            [sprintf('Identified order #%d', $order->id), 'Eligibility: No'],
        ];
    }

    private function approvalFor(Ticket $ticket, RefundEligibility $eligibility): Approval
    {
        return Approval::pending(
            $ticket->customerId,
            $eligibility->orderId,
            $eligibility->refundCents,
            $eligibility->reason,
            $this->clock->now(),
        );
    }
}
