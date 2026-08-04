<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The wording seam — the ONE interface between the workers and a model.
 *
 * `null` is its whole design:
 *
 *  - no key                → `NullPhraser`, which always returns `null`;
 *  - key present, call ok  → `AgentPhraser` returns the worker agent's text;
 *  - key present, call raises (expired key, no network, quota, rate limit)
 *    → the SAME `null`.
 *
 * So every caller has exactly one shape to handle — `$text ?? $template` — and
 * the keyless path is not a second code path bolted on for tests, it is the
 * fallback the live path degrades into.
 *
 * The model is never given a decision to make, only facts and a domain whose
 * agent knows how to say them. That is why a `null` costs prose and nothing else.
 */
interface Phraser
{
    public function phrase(SupportDomain $domain, string $facts): ?string;
}
