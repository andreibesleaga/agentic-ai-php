<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Support\HandleSupportMessage;
use App\Domain\Support\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Tests\Support\FixedClock;
use Tests\TestCase;

/**
 * The process boundary: exit codes and the exact transcript the reader sees.
 *
 * The whole turn is asserted as data (`Transcript::lines()`), which is why the
 * end-to-end expectation below is a literal block rather than a pile of
 * `expectsOutputToContain` calls.
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance") — Laravel feature tests extend
 * Tests\TestCase, which extends the framework TestCase, which extends PHPUnit's; the depth
 * is the framework's, not this example's.
 */
final class SupportCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->app->instance(ClockInterface::class, new FixedClock());
    }

    #[Test]
    public function handling_a_message_exits_zero_with_no_keys_and_no_network(): void
    {
        $this->artisan('support:handle', ['message' => ['my invoice is wrong']])
            ->expectsOutputToContain('mode: offline (keyword router, templated replies)')
            ->expectsOutputToContain('[Supervisor] route: billing')
            ->assertExitCode(0);
    }

    #[Test]
    public function the_default_message_and_customer_come_from_config(): void
    {
        $this->artisan('support:handle')
            ->expectsOutputToContain('Customer (CLT-001): I want a refund for my last order')
            ->assertExitCode(0);
    }

    #[Test]
    public function a_malformed_customer_id_is_refused_without_a_stack_trace(): void
    {
        $this->artisan('support:handle', ['message' => ['hello'], '--client-id' => 'nope'])
            ->expectsOutputToContain('is not a customer id')
            ->assertExitCode(2);
    }

    #[Test]
    public function the_whole_transcript_is_deterministic_offline(): void
    {
        $transcript = ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-003', 'my airbook laptop screen is cracked'),
        );

        self::assertSame([
            'Customer (CLT-003): my airbook laptop screen is cracked',
            '',
            '[Supervisor] route: technical (confidence 0.80, via keywords - matched cracked, screen)',
            "[Supervisor] I'll connect you to our Technical specialist...",
            "[Technical Specialist] tool lookup_orders(client_id='CLT-003') -> 2 order(s)",
            "[Technical Specialist] I've logged a replace for your AirBook Laptop 13\" (order #6). "
                ."Our earliest technician slot is 09:00-11:00 — tell me a day and I'll book it.",
            '[Technical Specialist] action: Identified device: LAP-AIR-13',
            '[Technical Specialist] action: Diagnosed: replace',
            '[Technical Specialist] action: Offered slot 09:00-11:00',
            '[Supervisor] resolution: resolved',
        ], $transcript->lines());
    }

    #[Test]
    public function listing_approvals_exits_zero_when_there_is_nothing_to_approve(): void
    {
        $this->artisan('support:approve')
            ->expectsOutputToContain('Nothing is waiting for approval.')
            ->assertExitCode(0);
    }

    #[Test]
    public function a_manager_can_list_and_then_approve_the_refund_the_agent_held(): void
    {
        $this->artisan('support:handle', ['message' => ['I want a refund for my last order']])
            ->assertExitCode(0);

        $this->artisan('support:approve')
            ->expectsOutputToContain('CLT-001')
            ->assertExitCode(0);

        $this->artisan('support:approve', ['id' => '1'])
            ->expectsOutputToContain('Approval #1 for order #15 ($49.99) is now approved.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('approvals', ['id' => 1, 'state' => 'approved']);
    }

    #[Test]
    public function rejecting_a_refund_is_one_flag_away(): void
    {
        $this->artisan('support:handle', ['message' => ['I want a refund for my last order']])->assertExitCode(0);

        $this->artisan('support:approve', ['id' => '1', '--reject' => true])
            ->expectsOutputToContain('is now rejected.')
            ->assertExitCode(0);
    }

    #[Test]
    public function approving_something_that_does_not_exist_fails_without_leaking_a_trace(): void
    {
        $this->artisan('support:approve', ['id' => '99'])
            ->expectsOutputToContain('Approval #99 does not exist.')
            ->assertExitCode(1);
    }

    #[Test]
    public function approving_twice_is_refused(): void
    {
        $this->artisan('support:handle', ['message' => ['I want a refund for my last order']])->assertExitCode(0);
        $this->artisan('support:approve', ['id' => '1'])->assertExitCode(0);

        $this->artisan('support:approve', ['id' => '1'])
            ->expectsOutputToContain('is already approved.')
            ->assertExitCode(1);
    }
}
