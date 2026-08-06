<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Support\BillingWorker;
use App\Application\Support\TechnicalWorker;
use App\Application\Support\TriageWorker;
use App\Domain\Support\RefundPolicy;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;
use App\Infrastructure\Ai\NullPhraser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\CannedPhraser;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryOrderRepository;

/**
 * The three specialists, exercised with an in-memory store and no model.
 *
 * The point every one of these tests makes is the same: the decisions, the tool
 * calls and the approval do not depend on the model. Swapping the phraser
 * changes the prose and nothing else.
 */
final class WorkerTest extends TestCase
{
    private function billing(?string $phrasing = null): BillingWorker
    {
        return new BillingWorker(
            InMemoryOrderRepository::withSampleOrders(),
            new RefundPolicy(),
            $phrasing === null ? new NullPhraser() : new CannedPhraser($phrasing),
            new FixedClock(),
        );
    }

    #[Test]
    public function billing_looks_up_the_orders_then_checks_the_latest_one(): void
    {
        $reply = $this->billing()->handle(Ticket::from('CLT-001', 'I want a refund for my last order'));

        self::assertSame(
            ["lookup_orders(client_id='CLT-001')", 'check_refund_eligibility(order_id=2)'],
            array_map(static fn ($call): string => $call->signature(), $reply->toolCalls),
        );
    }

    #[Test]
    public function an_eligible_refund_is_held_for_a_human_and_never_resolved_by_the_agent(): void
    {
        $reply = $this->billing()->handle(Ticket::from('CLT-001', 'I want a refund for my last order'));

        self::assertTrue($reply->requiresHumanApproval());
        self::assertNotNull($reply->approval);
        self::assertSame(14999, $reply->approval->amountCents);
        self::assertSame(FixedClock::INSTANT, $reply->approval->requestedAt->format(DATE_ATOM));
        self::assertContains('Pending manager approval', $reply->actionsTaken);
    }

    #[Test]
    public function an_ineligible_refund_is_refused_in_the_reply_and_creates_no_approval(): void
    {
        $reply = $this->billing()->handle(Ticket::from('CLT-002', 'refund my order'));

        self::assertFalse($reply->requiresHumanApproval());
        self::assertNull($reply->approval);
        self::assertSame(
            "Unfortunately, your order #16 is not eligible for a refund: Order status 'returned' — not eligible",
            $reply->text,
        );
    }

    #[Test]
    public function billing_says_so_when_the_customer_has_no_orders(): void
    {
        $reply = $this->billing()->handle(Ticket::from('CLT-009', 'refund please'));

        self::assertSame(BillingWorker::NO_ORDERS_TEXT, $reply->text);
        self::assertSame(['No orders on file'], $reply->actionsTaken);
        self::assertFalse($reply->requiresHumanApproval());
    }

    #[Test]
    public function the_model_wording_replaces_the_template_but_not_the_decision(): void
    {
        $phraser = new CannedPhraser('Sorted — a refund is on its way.');
        $worker = new BillingWorker(
            InMemoryOrderRepository::withSampleOrders(),
            new RefundPolicy(),
            $phraser,
            new FixedClock(),
        );

        $reply = $worker->handle(Ticket::from('CLT-001', 'I want a refund for my last order'));

        self::assertSame('Sorted — a refund is on its way.', $reply->text);
        self::assertTrue($reply->requiresHumanApproval());
        self::assertStringContainsString('Refund eligibility:', $phraser->factsSeen[0]);
    }

    #[Test]
    public function a_failed_or_empty_model_call_falls_back_to_the_same_templated_wording(): void
    {
        $offline = $this->billing()->handle(Ticket::from('CLT-001', 'I want a refund for my last order'));
        $failed = (new BillingWorker(
            InMemoryOrderRepository::withSampleOrders(),
            new RefundPolicy(),
            new CannedPhraser(null),
            new FixedClock(),
        ))->handle(Ticket::from('CLT-001', 'I want a refund for my last order'));

        self::assertSame($offline->text, $failed->text);
        self::assertSame('Your refund of $149.99 for order #2 is pending manager approval.', $failed->text);
    }

    #[Test]
    public function technical_identifies_the_device_the_message_names(): void
    {
        $worker = new TechnicalWorker(InMemoryOrderRepository::withSampleOrders(), new NullPhraser());

        $reply = $worker->handle(Ticket::from('CLT-001', 'my probook laptop screen is cracked'));

        self::assertSame(SupportDomain::Technical, $worker->domain());
        self::assertContains('Identified device: LAP-PRO-15', $reply->actionsTaken);
        self::assertContains('Diagnosed: replace', $reply->actionsTaken);
        self::assertContains('Offered slot 09:00-11:00', $reply->actionsTaken);
    }

    #[Test]
    public function technical_falls_back_to_the_newest_purchase_when_no_device_is_named(): void
    {
        $worker = new TechnicalWorker(InMemoryOrderRepository::withSampleOrders(), new NullPhraser());

        $reply = $worker->handle(Ticket::from('CLT-001', 'it stopped working'));

        self::assertContains('Identified device: ACC-KBRD', $reply->actionsTaken);
        self::assertContains('Diagnosed: repair', $reply->actionsTaken);
    }

    #[Test]
    public function technical_says_so_when_the_customer_has_no_device(): void
    {
        $worker = new TechnicalWorker(InMemoryOrderRepository::withSampleOrders(), new NullPhraser());

        $reply = $worker->handle(Ticket::from('CLT-009', 'my screen is cracked'));

        self::assertSame(TechnicalWorker::NO_DEVICE_TEXT, $reply->text);
        self::assertSame(['No device on file'], $reply->actionsTaken);
    }

    #[Test]
    public function triage_answers_from_the_coverage_table_and_touches_no_repository(): void
    {
        $reply = (new TriageWorker(new NullPhraser()))->handle(Ticket::from('CLT-001', 'what does my warranty cover?'));

        self::assertSame([], $reply->toolCalls);
        self::assertSame(['Answered from the coverage table'], $reply->actionsTaken);

        foreach (TriageWorker::WARRANTY_COVERAGE as $cover) {
            self::assertStringContainsString($cover, $reply->text);
        }
    }
}
