<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\DecideApproval;
use App\Application\Support\HandleSupportMessage;
use App\Domain\Support\ApprovalNotFound;
use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\ApprovalState;
use App\Domain\Support\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Tests\Support\FixedClock;
use Tests\TestCase;

/**
 * The hand-rolled human-in-the-loop, end to end: an eligible refund becomes a
 * row, and only a person turns that row into a decision.
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance") — Laravel feature tests extend
 * Tests\TestCase, which extends the framework TestCase, which extends PHPUnit's; the depth
 * is the framework's, not this example's.
 */
final class ApprovalFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->app->instance(ClockInterface::class, new FixedClock());
    }

    #[Test]
    public function an_eligible_refund_is_persisted_as_a_pending_approval(): void
    {
        $transcript = ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-001', 'I want a refund for my last order'),
        );

        self::assertNotNull($transcript->approvalId);
        $this->assertDatabaseHas('approvals', [
            'id' => $transcript->approvalId,
            'client_id' => 'CLT-001',
            'order_id' => 15,
            'amount_cents' => 4999,
            'state' => 'pending',
            'requested_at' => FixedClock::INSTANT,
            'decided_at' => null,
        ]);
    }

    #[Test]
    public function the_transcript_tells_the_customer_the_turn_is_not_resolved(): void
    {
        $transcript = ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-001', 'I want a refund for my last order'),
        );

        $last = $transcript->lines()[count($transcript->lines()) - 1];

        self::assertStringStartsWith('[Supervisor] resolution: pending manager approval', $last);
        self::assertStringContainsString('php artisan support:approve', $last);
    }

    #[Test]
    public function a_manager_approving_stamps_the_decision_with_the_injected_clock(): void
    {
        $transcript = ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-001', 'I want a refund for my last order'),
        );

        $this->app->instance(ClockInterface::class, new FixedClock('2026-03-05T14:00:00+00:00'));

        $approval = ($this->app->make(DecideApproval::class))(
            (int) $transcript->approvalId,
            ApprovalState::Approved,
        );

        self::assertSame(ApprovalState::Approved, $approval->state);
        self::assertSame('2026-03-05T14:00:00+00:00', $approval->decidedAt?->format(DATE_ATOM));
        self::assertSame([], $this->app->make(ApprovalRepository::class)->pending());
    }

    #[Test]
    public function rejecting_leaves_the_row_decided_and_out_of_the_pending_list(): void
    {
        $transcript = ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-001', 'I want a refund for my last order'),
        );

        ($this->app->make(DecideApproval::class))((int) $transcript->approvalId, ApprovalState::Rejected);

        $this->assertDatabaseHas('approvals', ['id' => $transcript->approvalId, 'state' => 'rejected']);
    }

    #[Test]
    public function deciding_an_approval_that_does_not_exist_is_a_typed_domain_failure(): void
    {
        $this->expectException(ApprovalNotFound::class);

        ($this->app->make(DecideApproval::class))(4242, ApprovalState::Approved);
    }

    #[Test]
    public function a_turn_that_needs_no_human_writes_no_approval_row(): void
    {
        ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-001', 'what does my warranty cover?'),
        );

        $this->assertDatabaseCount('approvals', 0);
    }
}
