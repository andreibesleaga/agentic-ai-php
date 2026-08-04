<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * A named regular expression loaded from `policies.yml`.
 *
 * The TypeScript original declares this shape twice — `PiiPattern` in
 * `types.ts` and `NamedPattern` in `heuristic-firewall.ts` — with identical
 * fields; one value object serves both here, as in the Python port.
 *
 * `regex` is a *JavaScript* pattern source, because the policy file is shared
 * across all three implementations. {@see \AgenticAi\Ch15\ComplianceProxy\Infrastructure\CompiledPattern}
 * is where it becomes a PCRE.
 */
final readonly class NamedPattern
{
    public function __construct(
        public string $name,
        public string $regex,
    ) {
    }
}
