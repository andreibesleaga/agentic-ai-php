<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * The verified identity of the calling agent.
 *
 * A token is an *identity*, not a permission grant: the proxy trusts the
 * signature to learn who is calling and which roles they claim, then asks
 * `policies.yml` what that role may actually do. That is why the informational
 * `allowedModels` / `maxTokens` claims the TypeScript original carries are not
 * modelled here — nothing reads them, and modelling them would invite someone
 * to enforce them, which would move policy back into the token.
 *
 * `exp` is not modelled either: expiry is verified by the JWT library before a
 * `JwtClaims` is ever constructed.
 */
final readonly class JwtClaims
{
    /** @param list<string> $roles */
    public function __construct(
        public string $subject,
        public array $roles,
        public ?string $dataBoundary = null,
    ) {
    }
}
