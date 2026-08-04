<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidPolicyException;
use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyRole;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;

/**
 * Turns the decoded YAML into the {@see Policy} value object.
 *
 * The whole file is validated up front, at startup, rather than field by field
 * at request time. A proxy that discovers halfway through a request that its
 * policy is malformed has already made an undefendable decision; refusing to
 * boot is the correct behaviour, and it is why every mapping error below is
 * fatal.
 *
 * The two section mappers exist because the policy file has two audiences: what
 * judges a request ({@see GuardsMapper}) and what constrains the deployment
 * ({@see ControlsMapper}).
 */
final class PolicyMapper
{
    public static function fromArray(ArrayReader $reader): Policy
    {
        try {
            return new Policy(
                $reader->string('version'),
                self::roles($reader),
                GuardsMapper::map($reader),
                ControlsMapper::map($reader),
            );
        } catch (MalformedDataException $exception) {
            throw new InvalidPolicyException('Invalid policy file: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @return array<string, PolicyRole> */
    private static function roles(ArrayReader $reader): array
    {
        $roles = [];
        foreach ($reader->sectionMap('roles') as $name => $role) {
            $roles[$name] = new PolicyRole(
                $role->stringList('allowed_models'),
                $role->int('max_tokens'),
                $role->stringList('tools'),
            );
        }

        return $roles;
    }
}
