<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Unit;

use AgenticAi\Ch01\EnterpriseRiskAuditor\ComplianceCheck;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Compliance stage — a direct translation of `tests/compliance.test.ts`.
 *
 * Same six cases, same assertions. `runComplianceCheck` is `async` in the
 * TypeScript only because its signature promises a future vector-DB call, so
 * the `resolves.toBeInstanceOf(Array)` case becomes a plain return check.
 */
final class ComplianceCheckTest extends TestCase
{
    private ComplianceCheck $check;

    protected function setUp(): void
    {
        $this->check = new ComplianceCheck();
    }

    // --- ported from tests/compliance.test.ts -------------------------------

    #[Test]
    public function it_exports_a_non_empty_policies_array(): void
    {
        self::assertNotEmpty(ComplianceCheck::INTERNAL_SECURITY_POLICIES);
    }

    #[Test]
    public function it_finds_no_gaps_when_docs_mention_mfa_soc2_aes256_and_vulnerability_disclosure(): void
    {
        $docs = 'We support Multi-Factor Authentication (MFA) for all users. SOC2 Type II '
            . 'certified annually. Data is encrypted using AES-256. We maintain a public '
            . 'vulnerability disclosure program.';

        self::assertSame([], $this->check->run($docs));
    }

    #[Test]
    public function it_finds_no_gaps_with_the_alternate_spellings(): void
    {
        $docs = 'All logins require multi-factor authentication. ISO 27001 certified since 2022. '
            . 'AES 256 encryption in use. Responsible disclosure policy on our website.';

        self::assertSame([], $this->check->run($docs));
    }

    #[Test]
    public function it_flags_missing_mfa_when_docs_never_mention_it(): void
    {
        $gaps = $this->check->run('We use AES-256 encryption. ISO 27001 certified. Vulnerability disclosure policy.');

        self::assertSame(['MFA implementation not explicitly mentioned in security docs.'], $gaps);
    }

    #[Test]
    public function it_flags_missing_certifications_when_docs_have_no_soc2_or_iso_27001(): void
    {
        $gaps = $this->check->run('We support MFA. Data encrypted at rest.');

        self::assertContains('Standard security certifications (SOC2/ISO) missing or not found.', $gaps);
    }

    #[Test]
    public function it_flags_every_policy_when_the_docs_are_empty(): void
    {
        self::assertCount(4, $this->check->run(''));
    }

    #[Test]
    public function it_always_returns_a_list_and_never_throws(): void
    {
        self::assertSame([], array_diff($this->check->run('random text'), $this->check->run('random text')));
    }

    // --- additions beyond the TypeScript suite -----------------------------

    #[Test]
    public function it_never_reports_more_gaps_than_there_are_policies(): void
    {
        self::assertCount(count(ComplianceCheck::INTERNAL_SECURITY_POLICIES), $this->check->run(''));
    }

    #[Test]
    public function it_is_deterministic_and_order_stable(): void
    {
        // The gap list feeds the LLM prompt, so its order is part of the contract.
        self::assertSame($this->check->run('We support MFA.'), $this->check->run('We support MFA.'));
    }

    #[Test]
    public function it_matches_certification_names_case_sensitively_like_the_typescript(): void
    {
        $lowercased = $this->check->run('mfa, aes-256, responsible disclosure, soc2 and iso 27001');

        self::assertSame(['Standard security certifications (SOC2/ISO) missing or not found.'], $lowercased);
    }
}
