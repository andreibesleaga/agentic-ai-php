<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\E2E;

use AgenticAi\Ch01\EnterpriseRiskAuditor\AuditFactory;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Message;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Role;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Scraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Status;
use AgenticAi\Ch01\EnterpriseRiskAuditor\VendorRiskState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * End to end: the real nodes, the real fixtures, no key and no network.
 *
 * This is the test the TypeScript suite does not have — it mocks either every
 * node or every service, so nothing there ever runs the whole audit. Here the
 * keyless path IS the product, so the whole audit runs: fixture fetch →
 * compliance → template summary → gate → decision, for both vendors and both
 * decisions.
 */
final class PipelineTest extends TestCase
{
    private const string THREAD = 'test-thread';

    private function audit(string $vendorUrl, ?bool $approved): VendorRiskState
    {
        $graph = (new AuditFactory([], dirname(__DIR__, 2) . '/fixtures'))->graph();
        $initial = new VendorRiskState($vendorUrl, [
            'messages' => [new Message("Begin vendor risk audit for: {$vendorUrl}", Role::Human)],
        ]);

        $halted = $graph->invoke($initial, self::THREAD);
        self::assertSame(Status::AwaitingApproval, $halted->status);

        if ($approved === null) {
            return $halted;
        }

        $graph->updateState(self::THREAD, $approved);

        return $graph->invoke(null, self::THREAD);
    }

    #[Test]
    public function an_offline_audit_of_a_weak_vendor_flags_every_control_and_scores_high(): void
    {
        $final = $this->audit('https://acme.com', true);

        self::assertSame('acme.com', $final->vendorName);
        self::assertStringContainsString('Acme Corp', $final->securityData ?? '');
        self::assertStringContainsString('breach', strtolower($final->breachNews ?? ''));
        self::assertCount(4, $final->complianceGaps);
        self::assertSame(93, $final->riskScore); // 20 base + 4x12 gaps + 25 breach penalty
        self::assertSame(Status::Complete, $final->status);
        // human + research + compliance + analysis + gate + finalize
        self::assertCount(6, $final->messages);
    }

    #[Test]
    public function an_offline_audit_of_a_strong_vendor_finds_no_gaps_and_scores_low(): void
    {
        $final = $this->audit('https://northwind-secure.example', true);

        self::assertSame([], $final->complianceGaps);
        self::assertSame(20, $final->riskScore);
        self::assertSame(Status::Complete, $final->status);
    }

    #[Test]
    public function an_offline_audit_of_an_unknown_vendor_degrades_instead_of_failing(): void
    {
        $final = $this->audit('https://no-fixture-for-this.example', true);

        self::assertSame(Scraper::NO_DOCS, $final->securityData);
        self::assertCount(4, $final->complianceGaps); // nothing proven is nothing passed
        self::assertSame(Status::Complete, $final->status);
    }

    #[Test]
    public function the_rejection_path_marks_the_vendor_for_manual_review(): void
    {
        $final = $this->audit('https://acme.com', false);
        $messages = $final->messages;

        self::assertSame(Status::Rejected, $final->status);
        self::assertStringContainsString('manual security review', end($messages)->content);
    }

    #[Test]
    public function nothing_is_finalized_without_a_decision(): void
    {
        // The whole point of the gate: the audit reaches a score and stops.
        $halted = $this->audit('https://acme.com', null);

        self::assertSame(Status::AwaitingApproval, $halted->status);
        self::assertNull($halted->approved);
        self::assertGreaterThan(0, $halted->riskScore);
    }

    #[Test]
    public function every_external_stage_runs_for_real_in_this_keyless_run(): void
    {
        // Fetch, search and summary all produced output against fixtures and
        // templates — none of them is stubbed away. That is this example's
        // definition of done.
        $final = $this->audit('https://acme.com', true);

        self::assertNotSame('', $final->breachNews);
        self::assertNotSame(Scraper::NO_DOCS, $final->securityData);
        self::assertStringContainsString('Risk Score:', $final->messages[3]->content);
    }

    #[Test]
    public function the_transcript_reads_in_the_order_the_pipeline_ran(): void
    {
        $final = $this->audit('https://acme.com', true);
        $roles = array_map(static fn (Message $m): string => $m->role->value, $final->messages);

        self::assertSame(['human', 'ai', 'ai', 'ai', 'ai', 'ai'], $roles);
        self::assertStringContainsString('Collected security artifacts', $final->messages[1]->content);
        self::assertStringContainsString('policy deviation(s)', $final->messages[2]->content);
        self::assertStringContainsString('Awaiting CISO approval', $final->messages[4]->content);
    }

    #[Test]
    public function the_same_audit_run_twice_produces_the_same_result(): void
    {
        self::assertSame(
            $this->audit('https://acme.com', true)->toArray(),
            $this->audit('https://acme.com', true)->toArray(),
        );
    }
}
