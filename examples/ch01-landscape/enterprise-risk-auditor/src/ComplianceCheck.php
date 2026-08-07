<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The compliance-RAG stand-in (port of `lib/services/compliance.ts`), unchanged
 * in spirit.
 *
 * In a full implementation this would embed the vendor's security docs and
 * query a vector DB of internal policy. For the Chapter 1 example it is
 * deliberate, readable string matching: the teaching point is *where* the check
 * sits in the pipeline and what it returns, not how clever the retrieval is.
 * Being dependency-free also makes the stage perfectly deterministic — the same
 * docs always yield the same gaps in the same order, and that order is part of
 * the contract, because it feeds the LLM prompt.
 *
 * The TypeScript writes four `if` statements; this port writes the same four
 * checks as a table, which puts each policy next to the evidence that satisfies
 * it and the gap it reports when nothing does.
 */
final class ComplianceCheck
{
    /**
     * The internal baseline, verbatim from the TypeScript original.
     *
     * @var list<string>
     */
    public const array INTERNAL_SECURITY_POLICIES = [
        'Must support MFA (Multi-Factor Authentication)',
        'Must have SOC2 Type II or ISO 27001 certification',
        'Must use AES-256 encryption for data at rest',
        'Must have a public vulnerability disclosure program',
    ];

    /**
     * One row per policy: any one `evidence` string proves it, otherwise `gap`
     * is reported. `caseSensitive` exists because the TypeScript matches the
     * certification names exactly — "soc2" in running prose is not a
     * certification — while every other check lower-cases first.
     *
     * @var list<array{policy: string, evidence: list<string>, caseSensitive: bool, gap: string}>
     */
    private const array RULES = [
        [
            'policy' => self::INTERNAL_SECURITY_POLICIES[0],
            'evidence' => ['mfa', 'multi-factor'],
            'caseSensitive' => false,
            'gap' => 'MFA implementation not explicitly mentioned in security docs.',
        ],
        [
            'policy' => self::INTERNAL_SECURITY_POLICIES[1],
            'evidence' => ['SOC2', 'ISO 27001'],
            'caseSensitive' => true,
            'gap' => 'Standard security certifications (SOC2/ISO) missing or not found.',
        ],
        [
            'policy' => self::INTERNAL_SECURITY_POLICIES[2],
            'evidence' => ['aes-256', 'aes 256'],
            'caseSensitive' => false,
            'gap' => 'AES-256 encryption at rest not explicitly documented.',
        ],
        [
            'policy' => self::INTERNAL_SECURITY_POLICIES[3],
            'evidence' => ['vulnerability disclosure', 'responsible disclosure'],
            'caseSensitive' => false,
            'gap' => 'No public vulnerability disclosure program found in security docs.',
        ],
    ];

    /**
     * One gap string per unmet policy. Never throws: unreadable or empty docs
     * simply mean every policy is unproven.
     *
     * @return list<string>
     */
    public function run(string $vendorMarkdown): array
    {
        $lowered = strtolower($vendorMarkdown);
        $gaps = [];

        foreach (self::RULES as $rule) {
            $haystack = $rule['caseSensitive'] ? $vendorMarkdown : $lowered;
            if (!$this->mentionsAny($haystack, $rule['evidence'])) {
                $gaps[] = $rule['gap'];
            }
        }

        return $gaps;
    }

    /** @param list<string> $needles */
    private function mentionsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
