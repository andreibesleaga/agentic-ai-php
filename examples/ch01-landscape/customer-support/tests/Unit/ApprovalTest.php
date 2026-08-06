<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Support\Approval;
use App\Domain\Support\ApprovalAlreadyDecided;
use App\Domain\Support\ApprovalState;
use App\Domain\Support\CustomerId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedClock;

final class ApprovalTest extends TestCase
{
    private function pending(): Approval
    {
        return Approval::pending(
            CustomerId::fromString('CLT-001'),
            1,
            129999,
            'Order delivered — eligible for full refund',
            (new FixedClock())->now(),
        );
    }

    #[Test]
    public function a_new_approval_starts_pending_and_undecided(): void
    {
        $approval = $this->pending();

        self::assertSame(ApprovalState::Pending, $approval->state);
        self::assertNull($approval->id);
        self::assertNull($approval->decidedAt);
        self::assertSame('$1299.99', $approval->formattedAmount());
    }

    #[Test]
    public function deciding_returns_a_new_instance_and_leaves_the_original_pending(): void
    {
        $approval = $this->pending();
        $decidedAt = (new FixedClock('2026-03-02T11:00:00+00:00'))->now();

        $approved = $approval->decide(ApprovalState::Approved, $decidedAt);

        self::assertSame(ApprovalState::Approved, $approved->state);
        self::assertSame($decidedAt, $approved->decidedAt);
        self::assertSame(ApprovalState::Pending, $approval->state, 'the original must be untouched');
    }

    #[Test]
    public function it_rejects_a_second_decision_on_an_already_decided_approval(): void
    {
        $decided = $this->pending()->decide(ApprovalState::Rejected, (new FixedClock())->now());

        $this->expectException(ApprovalAlreadyDecided::class);

        $decided->decide(ApprovalState::Approved, (new FixedClock())->now());
    }

    #[Test]
    public function it_rejects_deciding_an_approval_back_into_the_pending_state(): void
    {
        $this->expectException(ApprovalAlreadyDecided::class);

        $this->pending()->decide(ApprovalState::Pending, (new FixedClock())->now());
    }
}
