<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Agents\BillingAgent;
use App\Ai\Agents\Supervisor;
use App\Ai\Agents\TechnicalAgent;
use App\Application\Support\HandleSupportMessage;
use App\Domain\Support\KeywordRouter;
use App\Domain\Support\Router;
use App\Domain\Support\RoutingDecision;
use App\Domain\Support\RoutingSource;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;
use App\Infrastructure\Ai\SupervisorRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\Data\ToolCall;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * The chapter's lesson, tested twice over: once through the deterministic
 * keyword table, and once through laravel/ai's sub-agents-as-tools.
 *
 * Every test here runs with all provider keys blanked (see `phpunit.xml`), so
 * the live arm is exercised through `Agent::fake()` — laravel/ai's own offline
 * fake — and never over a socket.
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance") — Laravel feature tests extend
 * Tests\TestCase, which extends the framework TestCase, which extends PHPUnit's; the depth
 * is the framework's, not this example's.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") — a test that exercises both routing
 * arms wires the example's whole object graph by construction; the limit is enforced
 * without exception on app/.
 */
final class SupervisorRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function liveRouter(): SupervisorRouter
    {
        // The container binds the pure KeywordRouter while no key is set, which
        // is the point; the live arm is constructed explicitly here.
        return new SupervisorRouter($this->app->make(Supervisor::class), new KeywordRouter());
    }

    #[Test]
    public function with_no_provider_key_the_container_binds_the_deterministic_keyword_router(): void
    {
        self::assertInstanceOf(KeywordRouter::class, $this->app->make(Router::class));
    }

    #[Test]
    public function the_supervisor_routes_by_keyword_and_the_specialist_answers(): void
    {
        $transcript = ($this->app->make(HandleSupportMessage::class))(
            Ticket::from('CLT-001', 'my invoice is wrong'),
        );

        self::assertSame(SupportDomain::Billing, $transcript->decision->domain);
        self::assertSame(RoutingSource::Keywords, $transcript->decision->source);
        self::assertSame('Billing Specialist', $transcript->reply->agentName);
        self::assertSame("I'll connect you to our Billing specialist...", $transcript->handoff());
    }

    #[Test]
    public function the_route_is_read_off_the_sub_agent_tool_the_supervisor_delegated_to(): void
    {
        // The flagship laravel/ai capability: the workers are handed to the
        // supervisor's tools() as agents, so "delegate to Technical" arrives as
        // an ordinary tool call named after the routing domain.
        Supervisor::fake([
            new ToolCall('call-1', SupportDomain::Technical->value, ['task' => 'cracked screen']),
            'The Technical specialist will take it from here.',
        ])->preventStrayPrompts();

        TechnicalAgent::fake(["I've logged a replacement."])->preventStrayPrompts();

        $decision = $this->liveRouter()->route(Ticket::from('CLT-001', 'my laptop screen is cracked'));

        self::assertSame(SupportDomain::Technical, $decision->domain);
        self::assertSame(RoutingSource::Llm, $decision->source);
        self::assertSame(RoutingDecision::LLM_CONFIDENCE, $decision->confidence);
        self::assertSame('classified by the routing model', $decision->summary);

        Supervisor::assertPrompted(
            fn (object $prompt): bool => str_contains((string) $prompt->prompt, 'my laptop screen is cracked'),
        );
    }

    #[Test]
    public function a_supervisor_that_delegates_to_nothing_falls_back_to_the_keyword_table(): void
    {
        Supervisor::fake(['I think this is a billing matter.']);

        $decision = $this->liveRouter()->route(Ticket::from('CLT-001', 'my laptop screen is cracked'));

        self::assertSame(SupportDomain::Technical, $decision->domain);
        self::assertSame(RoutingSource::Keywords, $decision->source);
    }

    #[Test]
    public function a_failing_provider_call_produces_the_same_route_as_the_keyless_run(): void
    {
        // Arm three of the offline-fallback seam: a live key whose call blows up
        // must land on exactly the deterministic answer the keyless run gives.
        Supervisor::fake(fn (): never => throw new RuntimeException('502 Bad Gateway'));

        $ticket = Ticket::from('CLT-001', 'my laptop screen is cracked');

        $live = $this->liveRouter()->route($ticket);
        $offline = (new KeywordRouter())->route($ticket);

        self::assertSame($offline->domain, $live->domain);
        self::assertSame($offline->confidence, $live->confidence);
        self::assertSame($offline->summary, $live->summary);
        self::assertSame(RoutingSource::Keywords, $live->source);
    }

    #[Test]
    public function the_keyless_run_never_prompts_a_model_at_all(): void
    {
        Supervisor::fake()->preventStrayPrompts();
        BillingAgent::fake()->preventStrayPrompts();

        ($this->app->make(HandleSupportMessage::class))(Ticket::from('CLT-001', 'I want a refund for my last order'));

        Supervisor::assertNeverPrompted();
        BillingAgent::assertNeverPrompted();
    }
}
