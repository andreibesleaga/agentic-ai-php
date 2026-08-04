<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\FirewallVerdict;
use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;
use AgenticAi\Ch15\ComplianceProxy\Domain\SemanticFirewall;

/**
 * The semantic firewall: two families of rule over the concatenated message
 * content.
 *
 * 1. {@see InjectionPatterns} — hard-coded prompt-injection phrasings.
 * 2. Named security patterns from `policies.yml`, or
 *    {@see DefaultSecurityPatterns} when the file configures none.
 *
 * Heuristics, not a model: cheap, deterministic, explainable in the audit log
 * and reviewable by a human — the point is a *first* gate, not a complete one.
 * Deliberately hand-written (Appendix E.10); a classifier here would move the
 * lesson out of the reader's sight and add a network call to a guard that must
 * answer before the upstream socket opens.
 */
final readonly class HeuristicFirewall implements SemanticFirewall
{
    /** @var list<CompiledPattern> */
    private array $injectionPatterns;

    /** @var list<array{name: string, pattern: CompiledPattern}> */
    private array $securityPatterns;

    /** @param list<NamedPattern> $patterns */
    public function __construct(array $patterns)
    {
        $this->injectionPatterns = InjectionPatterns::compiled();

        $compiled = [];
        foreach ($patterns as $pattern) {
            $compiled[] = ['name' => $pattern->name, 'pattern' => CompiledPattern::fromJavaScript($pattern->regex)];
        }
        $this->securityPatterns = $compiled;
    }

    public function evaluate(ChatCompletionRequest $request): FirewallVerdict
    {
        $combined = $request->combinedContent();

        foreach ($this->injectionPatterns as $pattern) {
            if ($pattern->matches($combined)) {
                return FirewallVerdict::block(sprintf(
                    'Blocked by semantic firewall: matched injection pattern "%s"',
                    $pattern->source,
                ));
            }
        }

        foreach ($this->securityPatterns as $entry) {
            if ($entry['pattern']->matches($combined)) {
                return FirewallVerdict::block(sprintf(
                    'Blocked by semantic firewall: matched security pattern "%s"',
                    $entry['name'],
                ));
            }
        }

        return FirewallVerdict::allow();
    }
}
