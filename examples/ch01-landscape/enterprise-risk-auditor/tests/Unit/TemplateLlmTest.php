<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Unit;

use AgenticAi\Ch01\EnterpriseRiskAuditor\TemplateLlm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The offline half of the LLM seam. No TypeScript counterpart — the TS suite
 * mocks `generateText` away, which is exactly the code this port has to own
 * instead, because it is what a reader gets on the first keyless run.
 */
final class TemplateLlmTest extends TestCase
{
    private const string GAP = 'MFA implementation not explicitly mentioned in security docs.';

    private TemplateLlm $llm;

    protected function setUp(): void
    {
        $this->llm = new TemplateLlm();
    }

    #[Test]
    public function it_reports_itself_as_offline(): void
    {
        self::assertFalse($this->llm->isLive());
    }

    #[Test]
    public function its_score_follows_the_published_rule(): void
    {
        self::assertStringContainsString(
            'Risk Score: ' . TemplateLlm::BASE_SCORE . '/100',
            $this->llm->summarize([], 'No recent breaches found.'),
        );
        self::assertStringContainsString(
            'Risk Score: ' . (TemplateLlm::BASE_SCORE + TemplateLlm::GAP_WEIGHT) . '/100',
            $this->llm->summarize([self::GAP], null),
        );
        self::assertStringContainsString(
            'Risk Score: ' . (TemplateLlm::BASE_SCORE + TemplateLlm::GAP_WEIGHT + TemplateLlm::BREACH_PENALTY) . '/100',
            $this->llm->summarize([self::GAP], 'Confirmed data breach.'),
        );
    }

    #[Test]
    public function its_score_is_capped_at_100(): void
    {
        $manyGaps = array_map(static fn (int $n): string => "gap {$n}", range(1, 20));

        self::assertStringContainsString('Risk Score: 100/100', $this->llm->summarize($manyGaps, 'Confirmed data breach.'));
    }

    #[Test]
    public function it_is_deterministic(): void
    {
        self::assertSame($this->llm->summarize([self::GAP], 'x'), $this->llm->summarize([self::GAP], 'x'));
    }

    #[Test]
    public function it_names_every_gap_so_the_score_is_explainable(): void
    {
        $summary = $this->llm->summarize([self::GAP], null);

        self::assertStringContainsString(self::GAP, $summary);
        self::assertStringContainsString('1 unmet baseline control(s)', $summary);
    }

    #[Test]
    public function it_says_so_when_nothing_was_unmet(): void
    {
        self::assertStringContainsString('No unmet baseline controls', $this->llm->summarize([], null));
    }

    #[Test]
    public function it_admits_in_its_own_output_that_it_is_not_a_model(): void
    {
        self::assertStringContainsString('not by a model', $this->llm->summarize([], null));
    }

    /** @return iterable<string, array{string|null, bool}> */
    public static function breachCoverage(): iterable
    {
        yield 'confirmed breach' => ['Vendor confirmed a data breach affecting 10k records.', true];
        yield 'exposed bucket' => ['Credentials were exposed in a public bucket leak.', true];
        yield 'ransomware' => ['A ransomware group listed the vendor.', true];
        yield 'clean bill of health' => ['No recent data breaches found for this vendor.', false];
        yield 'no known incidents' => ['No known incidents.', false];
        yield 'no evidence' => ['No evidence of a leak was found.', false];
        yield 'empty' => ['', false];
        yield 'null' => [null, false];
        yield 'unrelated prose' => ['The vendor publishes a quarterly transparency report.', false];
    }

    #[Test]
    #[DataProvider('breachCoverage')]
    public function it_ignores_clean_bills_of_health_when_looking_for_a_breach(?string $news, bool $expected): void
    {
        // The canned search results literally contain the word "breaches" while
        // saying there were none; a naive keyword match would score every vendor.
        self::assertSame($expected, $this->llm->breachSignal($news));
    }

    #[Test]
    public function the_breach_penalty_is_the_only_difference_between_the_two_news_lines(): void
    {
        $clean = $this->llm->summarize([self::GAP], 'No recent breaches.');
        $dirty = $this->llm->summarize([self::GAP], 'Confirmed breach.');

        self::assertStringContainsString('No credible breach reporting', $clean);
        self::assertStringContainsString('indicates a security incident', $dirty);
    }
}
