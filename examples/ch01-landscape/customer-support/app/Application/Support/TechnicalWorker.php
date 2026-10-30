<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\Order;
use App\Domain\Support\OrderRepository;
use App\Domain\Support\Phraser;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;

/**
 * Port of the TypeScript `hardware.workflow.ts` with `scheduling.workflow.ts`
 * folded in: diagnose the fault, then offer the first technician slot.
 *
 * The two TypeScript workflows collapse into one because their split was a
 * consequence of the LangGraph topology, not of the domain — see the README's
 * simplifications section.
 */
final readonly class TechnicalWorker implements Worker
{
    public const string NAME = 'Technical Specialist';

    /** The technician slots from the TypeScript `get_available_slots` MCP tool. */
    public const array TECHNICIAN_SLOTS = ['09:00-11:00', '11:00-13:00', '14:00-16:00', '16:00-18:00'];

    /**
     * Words that make the hardware diagnosis a replacement rather than a repair.
     * The TypeScript worker asks the model for `recommendedAction`; offline that
     * has to be a rule, and a rule a reader can check beats a plausible guess.
     */
    public const array REPLACEMENT_TERMS = ['cracked', 'shattered', 'broken', 'replace', "won't turn on"];

    public const string NO_DEVICE_TEXT = "I couldn't find a device on your account, so I can't open a repair. "
        .'Please contact us with your purchase receipt for assistance.';

    public function __construct(
        private OrderRepository $orders,
        private Phraser $phraser,
    ) {
    }

    public function domain(): SupportDomain
    {
        return SupportDomain::Technical;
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
            return new WorkerReply(self::NAME, self::NO_DEVICE_TEXT, $calls, ['No device on file']);
        }

        return $this->reply($ticket, $this->identifyDevice($ticket, $found), $calls);
    }

    /**
     * `replace` when the message describes damage that cannot be repaired in
     * place, `repair` otherwise — the TypeScript `recommendedAction`, as a rule.
     */
    public function recommendedAction(Ticket $ticket): string
    {
        $text = $ticket->normalisedMessage();

        foreach (self::REPLACEMENT_TERMS as $term) {
            if (str_contains($text, $term)) {
                return 'replace';
            }
        }

        return 'repair';
    }

    /**
     * Which of the customer's products is the message about?
     *
     * Score each owned product by how many of its name/SKU words the message
     * mentions, and let the newest purchase win a tie — so "my laptop screen is
     * cracked" finds the laptop, and a message that names nothing falls back to
     * the most recent order.
     *
     * @param  non-empty-list<Order>  $owned
     */
    public function identifyDevice(Ticket $ticket, array $owned): Order
    {
        $text = $ticket->normalisedMessage();
        $best = null;
        $bestScore = -1;

        // Newest first, so an equal score keeps the most recent purchase.
        foreach (array_reverse($owned) as $order) {
            $score = $order->mentionScore($text);

            if ($score > $bestScore) {
                $best = $order;
                $bestScore = $score;
            }
        }

        return $best ?? $owned[count($owned) - 1];
    }

    /**
     * @param  list<ToolCall>  $calls
     */
    private function reply(Ticket $ticket, Order $device, array $calls): WorkerReply
    {
        $action = $this->recommendedAction($ticket);
        $slot = self::TECHNICIAN_SLOTS[0];

        $template = sprintf(
            "I've logged a %s for your %s (order #%d). Our earliest technician slot is %s — tell me a day and I'll book it.",
            $action,
            $device->productName,
            $device->id,
            $slot,
        );

        return new WorkerReply(
            agentName: self::NAME,
            text: $this->phraser->phrase($this->domain(), $this->facts($ticket, $device, $action, $slot)) ?? $template,
            toolCalls: $calls,
            actionsTaken: [
                sprintf('Identified device: %s', $device->sku),
                sprintf('Diagnosed: %s', $action),
                sprintf('Offered slot %s', $slot),
            ],
        );
    }

    /**
     * Everything the application already worked out, handed to the model so it
     * has prose to write and no decision to make.
     */
    private function facts(Ticket $ticket, Order $device, string $action, string $slot): string
    {
        return sprintf(
            "Customer message: \"%s\"\nDevice: %s (%s), order #%d.\nRecommended action: %s. Earliest technician slot: %s.",
            $ticket->message,
            $device->productName,
            $device->sku,
            $device->id,
            $action,
            $slot,
        );
    }
}
