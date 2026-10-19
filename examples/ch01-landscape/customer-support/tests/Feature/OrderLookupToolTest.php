<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Ai\Tools\OrderLookupTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Tools\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The one tool the specialist agents may call, exercised directly against the
 * seeded SQLite database — no model, no provider, no network.
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance") — Laravel feature tests extend
 * Tests\TestCase, which extends the framework TestCase, which extends PHPUnit's; the depth
 * is the framework's, not this example's.
 */
final class OrderLookupToolTest extends TestCase
{
    use RefreshDatabase;

    private OrderLookupTool $tool;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->tool = $this->app->make(OrderLookupTool::class);
    }

    #[Test]
    public function it_lists_the_customers_orders_oldest_first(): void
    {
        $lines = explode("\n", $this->tool->handle(new Request(['client_id' => 'CLT-001'])));

        self::assertStringContainsString('Order #1: ProBook Laptop 15" (LAP-PRO-15)', $lines[0]);
        self::assertStringContainsString('Order #2: Wireless Keyboard (ACC-KBRD)', $lines[1]);
        self::assertStringContainsString('Order #15: Fast Charger 65W (ACC-CHRG)', $lines[2]);
    }

    #[Test]
    public function it_reports_the_eligibility_of_the_most_recent_order(): void
    {
        $output = $this->tool->handle(new Request(['client_id' => 'CLT-002']));

        self::assertStringContainsString(
            "Most recent order #16 refund eligibility: Order status 'returned' — not eligible (refundable amount \$0.00).",
            $output,
        );
    }

    #[Test]
    public function it_formats_money_from_integer_cents(): void
    {
        self::assertStringContainsString('$1299.99', $this->tool->handle(new Request(['client_id' => 'CLT-001'])));
    }

    #[Test]
    public function an_unknown_customer_gets_a_plain_answer_rather_than_an_invented_order(): void
    {
        self::assertSame(
            OrderLookupTool::NO_ORDERS,
            $this->tool->handle(new Request(['client_id' => 'CLT-999'])),
        );
    }

    #[Test]
    public function a_malformed_customer_id_is_returned_in_band_so_the_model_can_correct_itself(): void
    {
        $output = $this->tool->handle(new Request(['client_id' => 'not-an-id']));

        self::assertStringContainsString('is not a customer id', $output);
    }

    #[Test]
    public function it_declares_a_required_client_id_to_the_model(): void
    {
        // The factory laravel/ai itself hands to `schema()` — see the
        // `MapsTools` concern in each gateway.
        $schema = $this->tool->schema(new JsonSchemaTypeFactory());

        self::assertArrayHasKey('client_id', $schema);
        self::assertSame(OrderLookupTool::NAME, $this->tool->name());
    }
}
