<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Support\CustomerId;
use App\Domain\Support\InvalidCustomerId;
use App\Domain\Support\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TicketTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function badIds(): array
    {
        return [
            'empty' => [''],
            'wrong prefix' => ['CUST-001'],
            'too few digits' => ['CLT-1'],
            'sql-ish' => ["CLT-001'; DROP TABLE orders; --"],
        ];
    }

    #[Test]
    #[DataProvider('badIds')]
    public function it_rejects_anything_that_is_not_a_customer_id(string $value): void
    {
        $this->expectException(InvalidCustomerId::class);

        CustomerId::fromString($value);
    }

    #[Test]
    public function it_accepts_a_customer_id_with_surrounding_whitespace(): void
    {
        self::assertSame('CLT-001', CustomerId::fromString('  CLT-001 ')->value);
    }

    #[Test]
    public function a_ticket_trims_its_message_and_exposes_a_lower_cased_form(): void
    {
        $ticket = Ticket::from('CLT-001', "  My SCREEN is Cracked\n");

        self::assertSame('My SCREEN is Cracked', $ticket->message);
        self::assertSame('my screen is cracked', $ticket->normalisedMessage());
    }
}
