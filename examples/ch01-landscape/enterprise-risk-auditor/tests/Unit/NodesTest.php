<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Unit;

use AgenticAi\Ch01\EnterpriseRiskAuditor\Auditor;
use AgenticAi\Ch01\EnterpriseRiskAuditor\ComplianceCheck;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Message;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Nodes;
use AgenticAi\Ch01\EnterpriseRiskAuditor\RiskLlm;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Role;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Scraper;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Searcher;
use AgenticAi\Ch01\EnterpriseRiskAuditor\Status;
use AgenticAi\Ch01\EnterpriseRiskAuditor\VendorRiskState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The audit stages — a translation of `tests/nodes.test.ts`.
 *
 * Same cases, same assertions. Where the TypeScript calls
 * `vi.mock('../lib/services/...')`, this port hands {@see Nodes} stub
 * collaborators: the seams are constructor arguments, so nothing is patched.
 *
 * PHPMD's class-size and coupling limits are written for production classes.
 * A test class names every type it exercises and grows one public method per
 * behaviour, which is precisely the house style — so the relevant rules are
 * suppressed here rather than obeyed by merging assertions.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.ExcessiveClassLength")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
final class NodesTest extends TestCase
{
    private const string SUMMARY = 'Risk Score: 72. The vendor has moderate exposure due to unclear MFA documentation.';

    private const string GAP = 'MFA implementation not explicitly mentioned in security docs.';

    private RecordingLlm $llm;

    private VendorRiskState $baseState;

    protected function setUp(): void
    {
        $this->llm = new RecordingLlm(self::SUMMARY);
        $this->baseState = new VendorRiskState('https://acme.com', [
            'messages' => [new Message('Start audit', Role::Human)],
        ]);
    }

    private function nodes(?RiskLlm $llm = null): Nodes
    {
        return new Nodes(
            new Auditor(
                new StubScraper('MFA supported. SOC2 certified.'),
                new StubSearcher(['No breaches found.']),
            ),
            new ComplianceCheck(),
            $llm ?? $this->llm,
        );
    }

    // --- researchNode ------------------------------------------------------

    #[Test]
    public function research_sets_security_data_breach_news_vendor_name_and_status(): void
    {
        $result = $this->nodes()->research($this->baseState);

        self::assertStringContainsString('MFA', $result['securityData'] ?? '');
        self::assertStringContainsString('No breaches', $result['breachNews'] ?? '');
        self::assertSame('acme.com', $result['vendorName'] ?? null);
        self::assertSame(Status::RagCheck, $result['status'] ?? null);
    }

    #[Test]
    public function research_returns_exactly_one_delta_message(): void
    {
        // The `messages` channel accumulates, so each node must return ONLY its
        // own new message. Returning [...state.messages, msg] here caused
        // quadratic duplication in the original — lock it to exactly 1.
        $state = $this->baseState->withDelta(['messages' => [new Message('b'), new Message('c')]]);

        self::assertCount(1, $this->nodes()->research($state)['messages'] ?? []);
    }

    /** @return iterable<string, array{string, string}> */
    public static function vendorUrls(): iterable
    {
        yield 'https' => ['https://acme.com', 'acme.com'];
        yield 'http with trailing slash' => ['http://acme.com/', 'acme.com'];
        yield 'https with trailing slash' => ['https://acme.com/', 'acme.com'];
        yield 'bare host' => ['acme.com', 'acme.com'];
    }

    #[Test]
    #[DataProvider('vendorUrls')]
    public function research_strips_the_scheme_and_trailing_slash(string $url, string $expected): void
    {
        self::assertSame($expected, $this->nodes()->research(new VendorRiskState($url))['vendorName'] ?? null);
    }

    // --- complianceNode ----------------------------------------------------

    #[Test]
    public function compliance_returns_gaps_and_sets_status_to_analyzing(): void
    {
        $state = $this->baseState->withDelta(['securityData' => 'MFA supported.']);

        $result = $this->nodes()->compliance($state);

        self::assertCount(3, $result['complianceGaps'] ?? []);
        self::assertSame(Status::Analyzing, $result['status'] ?? null);
    }

    #[Test]
    public function compliance_returns_exactly_one_delta_message(): void
    {
        $state = $this->baseState->withDelta(['securityData' => 'MFA supported.', 'messages' => [new Message('b')]]);

        self::assertCount(1, $this->nodes()->compliance($state)['messages'] ?? []);
    }

    #[Test]
    public function compliance_reads_missing_security_data_as_empty_docs(): void
    {
        // Nothing proven is nothing passed: every policy is reported unmet.
        self::assertCount(4, $this->nodes()->compliance($this->baseState)['complianceGaps'] ?? []);
    }

    #[Test]
    public function compliance_counts_the_deviations_in_its_message(): void
    {
        $messages = $this->nodes()->compliance($this->baseState)['messages'] ?? [];

        self::assertSame('Identified 4 policy deviation(s).', $messages[0]->content ?? '');
    }

    // --- analysisNode ------------------------------------------------------

    #[Test]
    public function analysis_extracts_the_numeric_risk_score_72_from_the_llm_text(): void
    {
        $state = $this->baseState->withDelta(['complianceGaps' => ['MFA unclear'], 'breachNews' => 'None.']);

        $result = $this->nodes()->analysis($state);

        self::assertSame(72, $result['riskScore'] ?? null);
        self::assertSame(Status::Complete, $result['status'] ?? null);
    }

    #[Test]
    public function analysis_clamps_the_score_to_the_0_100_range(): void
    {
        $nodes = $this->nodes(new RecordingLlm('Risk Score: 999 — extreme risk.'));

        self::assertLessThanOrEqual(100, $nodes->analysis($this->baseState)['riskScore'] ?? 0);
    }

    #[Test]
    public function analysis_defaults_to_50_when_the_answer_contains_no_integer(): void
    {
        $nodes = $this->nodes(new RecordingLlm('The vendor looks broadly acceptable.'));

        self::assertSame(Nodes::DEFAULT_SCORE, $nodes->analysis($this->baseState)['riskScore'] ?? null);
    }

    #[Test]
    public function analysis_returns_exactly_one_delta_message(): void
    {
        $state = $this->baseState->withDelta(['messages' => [new Message('b')]]);

        self::assertCount(1, $this->nodes()->analysis($state)['messages'] ?? []);
    }

    #[Test]
    public function analysis_passes_the_gaps_and_the_news_to_the_llm(): void
    {
        $state = $this->baseState->withDelta(['complianceGaps' => [self::GAP], 'breachNews' => 'Nothing found.']);

        $this->nodes()->analysis($state);

        self::assertSame([[[self::GAP], 'Nothing found.']], $this->llm->calls);
    }

    // --- approvalGateNode --------------------------------------------------

    #[Test]
    public function approval_gate_sets_status_to_awaiting_approval(): void
    {
        $state = $this->baseState->withDelta(['riskScore' => 72, 'status' => Status::Complete]);

        self::assertSame(Status::AwaitingApproval, $this->nodes()->approvalGate($state)['status'] ?? null);
    }

    #[Test]
    public function approval_gate_includes_the_risk_score_in_the_message(): void
    {
        $state = $this->baseState->withDelta(['riskScore' => 72, 'status' => Status::Complete]);

        $messages = $this->nodes()->approvalGate($state)['messages'] ?? [];

        self::assertStringContainsString('72', $messages[0]->content ?? '');
    }

    #[Test]
    public function approval_gate_returns_exactly_one_delta_message(): void
    {
        $state = $this->baseState->withDelta(['riskScore' => 72, 'messages' => [new Message('b')]]);

        self::assertCount(1, $this->nodes()->approvalGate($state)['messages'] ?? []);
    }

    // --- the pipeline itself -----------------------------------------------

    #[Test]
    public function the_pipeline_lists_the_four_nodes_in_the_typescript_edge_order(): void
    {
        self::assertSame(
            [Nodes::RESEARCH, Nodes::COMPLIANCE, Nodes::ANALYZE, Nodes::APPROVAL_GATE],
            array_keys($this->nodes()->pipeline()),
        );
    }

    #[Test]
    public function no_node_mutates_the_state_it_was_given(): void
    {
        // Nodes are delta producers; the reducer owns all merging.
        $nodes = $this->nodes();
        $before = $this->baseState->toArray();

        $nodes->research($this->baseState);
        $nodes->compliance($this->baseState);
        $nodes->analysis($this->baseState);
        $nodes->approvalGate($this->baseState);

        self::assertSame($before, $this->baseState->toArray());
    }
}

/** Records what the analysis node asked for, and answers with fixed text. */
final class RecordingLlm implements RiskLlm
{
    /** @var list<array{list<string>, string|null}> */
    public array $calls = [];

    public function __construct(private readonly string $text)
    {
    }

    public function isLive(): bool
    {
        return false;
    }

    /** @param list<string> $complianceGaps */
    public function summarize(array $complianceGaps, ?string $breachNews): string
    {
        $this->calls[] = [$complianceGaps, $breachNews];

        return $this->text;
    }
}

final class StubScraper implements Scraper
{
    /** @var list<string> */
    public array $urls = [];

    public function __construct(private readonly string $markdown)
    {
    }

    public function scrape(string $url): string
    {
        $this->urls[] = $url;

        return $this->markdown;
    }
}

final class StubSearcher implements Searcher
{
    /** @var list<string> */
    public array $queries = [];

    /** @param list<string> $results */
    public function __construct(private readonly array $results)
    {
    }

    /** @return list<string> */
    public function search(string $query): array
    {
        $this->queries[] = $query;

        return $this->results;
    }
}
