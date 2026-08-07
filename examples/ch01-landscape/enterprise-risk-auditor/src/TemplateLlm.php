<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The offline half of the LLM seam — the whole reason this example runs keyless.
 *
 * It writes the same *kind* of paragraph the CISO-auditor prompt asks for, from
 * a rule it prints in its own output: `base 20 + 12 per unmet control + 25 if
 * the search results describe an actual incident`, capped at 100. Publishing
 * the rule is the point — a demo score nobody can explain is worse than no
 * score.
 *
 * Be clear about what this is not: it is not a risk model. It exists so the
 * pipeline, the score-extraction regex and the approval gate can all be
 * exercised end to end with no key, which is exactly what a reader cloning this
 * repo gets on the first run.
 */
final class TemplateLlm implements RiskLlm
{
    public const int BASE_SCORE = 20;

    public const int GAP_WEIGHT = 12;

    public const int BREACH_PENALTY = 25;

    public const int MAX_SCORE = 100;

    /** @var list<string> */
    private const array BREACH_TERMS = ['breach', 'leak', 'ransomware', 'exposed', 'incident'];

    /** @var list<string> */
    private const array NEGATIONS = ['no recent', 'no known', 'no reported', 'none found', 'no evidence'];

    public function isLive(): bool
    {
        return false;
    }

    /** @param list<string> $complianceGaps */
    public function summarize(array $complianceGaps, ?string $breachNews): string
    {
        $flagged = $this->breachSignal($breachNews);
        $penalty = $flagged ? self::BREACH_PENALTY : 0;
        $score = min(self::MAX_SCORE, self::BASE_SCORE + self::GAP_WEIGHT * count($complianceGaps) + $penalty);

        $newsLine = $flagged
            ? 'Public reporting indicates a security incident, which raises the score.'
            : 'No credible breach reporting was found in the search results.';

        return sprintf(
            'Risk Score: %d/%d. %s %s Scored offline from a fixed rule '
            . '(base %d + %d/gap + %d if breached), not by a model.',
            $score,
            self::MAX_SCORE,
            $this->gapLine($complianceGaps),
            $newsLine,
            self::BASE_SCORE,
            self::GAP_WEIGHT,
            self::BREACH_PENALTY,
        );
    }

    /**
     * True when the coverage reads like an actual incident rather than a clean
     * bill of health. The canned results literally contain the word "breaches"
     * while saying there were none, so a naive keyword match would score every
     * vendor as compromised — hence the negation check first.
     */
    public function breachSignal(?string $breachNews): bool
    {
        $text = strtolower($breachNews ?? '');
        if ($text === '') {
            return false;
        }

        $mentions = static fn (string $needle): bool => str_contains($text, $needle);
        if (array_filter(self::NEGATIONS, $mentions) !== []) {
            return false;
        }

        return array_filter(self::BREACH_TERMS, $mentions) !== [];
    }

    /** @param list<string> $complianceGaps */
    private function gapLine(array $complianceGaps): string
    {
        if ($complianceGaps === []) {
            return "No unmet baseline controls were found in the vendor's security documentation.";
        }

        return sprintf(
            '%d unmet baseline control(s): %s',
            count($complianceGaps),
            implode('; ', $complianceGaps),
        );
    }
}
