<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\JwtClaims;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyRole;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyEngine;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyResult;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\PiiDetector;

/**
 * Policy-as-code: four checks, all driven by `policies.yml`.
 *
 * Model allowlist, per-role token ceiling, tool allowlist (`*` for any) and PII
 * blocking. Editing the YAML changes what every agent may do without touching a
 * line of code — which is the point of putting governance at the network layer
 * rather than in each agent.
 *
 * An unknown role is fatal on its own and returns immediately: there is no
 * "default deny with details" to report, because with no role there is nothing
 * to compare a request against.
 */
final readonly class YamlPolicyEngine implements PolicyEngine
{
    private PiiDetector $piiDetector;

    public function __construct(private Policy $policy)
    {
        $this->piiDetector = new PiiDetector($policy->guards->pii->patterns);
    }

    public function policy(): Policy
    {
        return $this->policy;
    }

    public function evaluate(JwtClaims $claims, ChatCompletionRequest $request): PolicyResult
    {
        $role = $this->policy->resolveRole($claims->roles);
        if ($role === null) {
            return PolicyResult::from([
                new PolicyViolation(sprintf('No matching role found for roles: [%s]', implode(', ', $claims->roles))),
            ]);
        }

        return PolicyResult::from([
            ...$this->checkModel($role, $request),
            ...$this->checkMaxTokens($role, $request),
            ...$this->checkTools($role, $request),
            ...$this->checkPii($request),
        ]);
    }

    public function tokenCeiling(JwtClaims $claims): ?int
    {
        return $this->policy->resolveRole($claims->roles)?->maxTokens;
    }

    /** @return list<PolicyViolation> */
    private function checkModel(PolicyRole $role, ChatCompletionRequest $request): array
    {
        if ($role->allowsModel($request->model)) {
            return [];
        }

        return [new PolicyViolation(sprintf(
            'Model "%s" not allowed for role. Allowed: [%s]',
            $request->model,
            implode(', ', $role->allowedModels),
        ))];
    }

    /** @return list<PolicyViolation> */
    private function checkMaxTokens(PolicyRole $role, ChatCompletionRequest $request): array
    {
        if ($request->maxTokens === null || $request->maxTokens <= $role->maxTokens) {
            return [];
        }

        return [new PolicyViolation(sprintf(
            'max_tokens %d exceeds role limit of %d',
            $request->maxTokens,
            $role->maxTokens,
        ))];
    }

    /** @return list<PolicyViolation> */
    private function checkTools(PolicyRole $role, ChatCompletionRequest $request): array
    {
        if ($request->tools === [] || $role->allowsAnyTool()) {
            return [];
        }

        $violations = [];
        foreach ($request->tools as $tool) {
            if (!$role->allowsTool($tool->functionName)) {
                $violations[] = new PolicyViolation(sprintf('Tool "%s" not allowed for role', $tool->functionName));
            }
        }

        return $violations;
    }

    /** @return list<PolicyViolation> */
    private function checkPii(ChatCompletionRequest $request): array
    {
        if (!$this->policy->guards->pii->blocks()) {
            return [];
        }

        $types = [];
        foreach ($this->piiDetector->detect($request->combinedContent()) as $match) {
            $types[$match->type] = true;
        }
        if ($types === []) {
            return [];
        }

        return [new PolicyViolation(sprintf('PII detected: [%s]', implode(', ', array_keys($types))))];
    }
}
