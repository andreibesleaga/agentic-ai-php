<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/**
 * The parsed `policies.yml` — the governance rules as a value object.
 *
 * Read once at startup and then immutable, which is the whole reason a policy
 * change needs a restart: a request judged halfway through a file rewrite could
 * not be explained afterwards, and an unexplainable decision is worthless in an
 * audit.
 *
 * The seven top-level YAML sections are grouped into {@see PolicyGuards} (what
 * judges a request) and {@see PolicyControls} (what constrains the deployment)
 * so that no constructor in this example exceeds the repository's
 * four-parameter budget.
 */
final readonly class Policy
{
    /** @param array<string, PolicyRole> $roles */
    public function __construct(
        public string $version,
        public array $roles,
        public PolicyGuards $guards,
        public PolicyControls $controls,
    ) {
    }

    /**
     * The first claimed role the policy file knows about wins.
     *
     * @param list<string> $roleNames
     */
    public function resolveRole(array $roleNames): ?PolicyRole
    {
        foreach ($roleNames as $roleName) {
            if (isset($this->roles[$roleName])) {
                return $this->roles[$roleName];
            }
        }

        return null;
    }
}
