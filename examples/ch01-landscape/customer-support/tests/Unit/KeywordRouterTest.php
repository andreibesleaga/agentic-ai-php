<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Support\KeywordRouter;
use App\Domain\Support\RoutingSource;
use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The offline classifier. Pure code, so this tier needs no framework, no
 * database and no container.
 */
final class KeywordRouterTest extends TestCase
{
    /**
     * @return array<string, array{string, SupportDomain}>
     */
    public static function messages(): array
    {
        return [
            'refund request' => ['I want a refund for my last order', SupportDomain::Billing],
            'wrong invoice' => ['my invoice is wrong', SupportDomain::Billing],
            'cracked screen' => ['my laptop screen is cracked', SupportDomain::Technical],
            'technician visit' => ['can a technician visit to repair it', SupportDomain::Technical],
            'warranty question' => ['what does my warranty cover?', SupportDomain::Triage],
            'unclassifiable' => ['hello there', SupportDomain::Triage],
        ];
    }

    #[Test]
    #[DataProvider('messages')]
    public function it_routes_a_message_to_the_domain_with_the_most_keyword_votes(
        string $message,
        SupportDomain $expected,
    ): void {
        $decision = (new KeywordRouter())->route(Ticket::from('CLT-001', $message));

        self::assertSame($expected, $decision->domain);
        self::assertSame(RoutingSource::Keywords, $decision->source);
    }

    #[Test]
    public function it_sends_a_message_that_matches_nothing_to_the_generalist(): void
    {
        $decision = (new KeywordRouter())->route(Ticket::from('CLT-001', 'hello there'));

        self::assertSame(SupportDomain::Triage, $decision->domain);
        self::assertSame(KeywordRouter::NO_MATCH_CONFIDENCE, $decision->confidence);
        self::assertSame('no routing keyword matched', $decision->summary);
    }

    #[Test]
    public function it_reports_the_keywords_that_decided_the_route(): void
    {
        $decision = (new KeywordRouter())->route(Ticket::from('CLT-001', 'my screen is cracked and broken'));

        self::assertSame('matched broken, cracked, screen', $decision->summary);
    }

    #[Test]
    public function confidence_grows_with_each_matched_keyword_and_stops_at_the_ceiling(): void
    {
        $one = (new KeywordRouter())->route(Ticket::from('CLT-001', 'refund please'));
        $two = (new KeywordRouter())->route(Ticket::from('CLT-001', 'refund my payment'));

        self::assertSame(0.65, $one->confidence);
        self::assertSame(0.8, $two->confidence);

        $many = (new KeywordRouter())->route(Ticket::from(
            'CLT-001',
            'refund payment invoice billed billing overcharged order receipt dispute',
        ));

        self::assertSame(KeywordRouter::MAX_CONFIDENCE, $many->confidence);
    }

    #[Test]
    public function a_tie_breaks_toward_the_first_domain_in_the_table(): void
    {
        // "order" votes billing, "broken" votes technical: one each.
        $decision = (new KeywordRouter())->route(Ticket::from('CLT-001', 'my order arrived broken'));

        self::assertSame(SupportDomain::Billing, $decision->domain);
        self::assertSame(array_key_first(KeywordRouter::KEYWORDS), $decision->domain->value);
    }

    #[Test]
    public function routing_is_case_insensitive(): void
    {
        $decision = (new KeywordRouter())->route(Ticket::from('CLT-001', 'I WANT A REFUND'));

        self::assertSame(SupportDomain::Billing, $decision->domain);
    }
}
