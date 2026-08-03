<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Unit;

use AgenticAi\Ch01\EnterpriseRiskAuditor\Message;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Role;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Status;
use AgenticAi\Ch01\EnterpriseRiskAuditor\VendorRiskState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The channel reducers. The TypeScript declares them inline in the `StateGraph`
 * channel map, so there is no TS test file for them — but they are the one
 * place state is merged, which makes them worth pinning directly.
 */
final class VendorRiskStateTest extends TestCase
{
    #[Test]
    public function it_starts_with_the_typescript_channel_defaults(): void
    {
        $state = new VendorRiskState('https://acme.com');

        self::assertSame([], $state->messages);
        self::assertSame('', $state->vendorName);
        self::assertNull($state->securityData);
        self::assertNull($state->breachNews);
        self::assertSame([], $state->complianceGaps);
        self::assertSame(0, $state->riskScore);
        self::assertSame(Status::Scanning, $state->status);
        self::assertNull($state->approved);
    }

    #[Test]
    public function it_concatenates_messages_and_overwrites_everything_else(): void
    {
        $state = new VendorRiskState('https://acme.com', ['messages' => [new Message('a', Role::Human)]]);

        $merged = $state->withDelta(['riskScore' => 72, 'messages' => [new Message('b')]]);

        self::assertSame(72, $merged->riskScore);
        self::assertSame(['a', 'b'], array_map(static fn (Message $m): string => $m->content, $merged->messages));
    }

    #[Test]
    public function it_never_mutates_the_state_it_merges_into(): void
    {
        $state = new VendorRiskState('https://acme.com', ['messages' => [new Message('a')]]);

        $state->withDelta(['riskScore' => 72, 'messages' => [new Message('b')]]);

        self::assertSame(0, $state->riskScore);
        self::assertCount(1, $state->messages);
    }

    #[Test]
    public function an_absent_key_leaves_the_field_untouched(): void
    {
        $state = new VendorRiskState('https://acme.com', ['riskScore' => 40, 'vendorName' => 'acme.com']);

        $merged = $state->withDelta(['status' => Status::Complete]);

        self::assertSame(40, $merged->riskScore);
        self::assertSame('acme.com', $merged->vendorName);
        self::assertSame(Status::Complete, $merged->status);
    }

    #[Test]
    public function a_null_value_falls_through_to_the_previous_one_like_the_typescript_reducer(): void
    {
        // The TS reducers are literally `(p, n) => n ?? p`.
        $state = new VendorRiskState('https://acme.com', ['securityData' => 'kept']);

        self::assertSame('kept', $state->withDelta(['securityData' => null])->securityData);
    }

    #[Test]
    public function an_empty_gap_list_overwrites_a_populated_one(): void
    {
        // Zero gaps is a real result, not "no update" — a clean vendor must be
        // able to clear a previous run's findings.
        $state = new VendorRiskState('https://acme.com', ['complianceGaps' => ['x']]);

        self::assertSame([], $state->withDelta(['complianceGaps' => []])->complianceGaps);
    }

    #[Test]
    public function it_keeps_the_vendor_url_across_every_merge(): void
    {
        $state = new VendorRiskState('https://acme.com');

        self::assertSame('https://acme.com', $state->withDelta(['riskScore' => 1])->vendorUrl);
    }

    #[Test]
    public function it_projects_to_a_json_friendly_array(): void
    {
        $state = new VendorRiskState('https://acme.com', [
            'messages' => [new Message('hello', Role::Human)],
            'status' => Status::AwaitingApproval,
            'riskScore' => 93,
        ]);

        $array = $state->toArray();

        self::assertSame('awaiting_approval', $array['status']);
        self::assertSame(93, $array['riskScore']);
        self::assertSame([['role' => 'human', 'content' => 'hello']], $array['messages']);
        self::assertIsString(json_encode($array, JSON_THROW_ON_ERROR));
    }
}
