<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;
use AgenticAi\Ch15\ComplianceProxy\Domain\PiiMatch;

/**
 * Regex PII detection.
 *
 * The patterns are *not* hard-coded here — they come from the `pii:` section of
 * `policies.yml`, so adding a passport-number rule is a policy edit rather than
 * a code change. Kept hand-written (Appendix E.10): a detection library would
 * hide the mechanism Chapter 15 is teaching, and the rules a reader can read are
 * the rules a reviewer can sign off.
 */
final readonly class PiiDetector
{
    /** @var list<array{name: string, pattern: CompiledPattern}> */
    private array $patterns;

    /** @param list<NamedPattern> $patterns */
    public function __construct(array $patterns)
    {
        $compiled = [];
        foreach ($patterns as $pattern) {
            $compiled[] = ['name' => $pattern->name, 'pattern' => CompiledPattern::fromJavaScript($pattern->regex)];
        }
        $this->patterns = $compiled;
    }

    /**
     * Every match of every pattern, in pattern order.
     *
     * @return list<PiiMatch>
     */
    public function detect(string $text): array
    {
        $matches = [];
        foreach ($this->patterns as $entry) {
            foreach ($entry['pattern']->allMatches($text) as $found) {
                $matches[] = new PiiMatch($entry['name'], $found);
            }
        }

        return $matches;
    }
}
