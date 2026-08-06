<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\NamedPattern;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\AtRestEncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\ContentSafetyPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EnforcementAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EuAiActPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\InTransitEncryptionPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PiiAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PiiPolicy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\Policy;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyControls;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyGuards;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PolicyRole;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\RateLimitPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The rules `policies.yml` becomes, exercised without a file. *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") this class exercises the
 * whole `Domain\Policy` namespace, so it necessarily names all of it.
 */
final class PolicyValueObjectsTest extends TestCase
{
    #[Test]
    public function the_first_claimed_role_the_policy_knows_about_wins(): void
    {
        $policy = self::policy([
            'writer' => new PolicyRole(['gpt-4o-mini'], 2048, ['*']),
            'researcher' => new PolicyRole(['gpt-4o'], 4096, ['web_search']),
        ]);

        $resolved = $policy->resolveRole(['unknown', 'researcher', 'writer']);

        self::assertNotNull($resolved);
        self::assertSame(4096, $resolved->maxTokens);
    }

    #[Test]
    public function an_identity_claiming_no_known_role_resolves_to_nothing(): void
    {
        self::assertNull(self::policy()->resolveRole(['hacker']));
    }

    #[Test]
    public function an_identity_claiming_no_roles_at_all_resolves_to_nothing(): void
    {
        self::assertNull(self::policy()->resolveRole([]));
    }

    #[Test]
    public function a_role_allows_only_the_models_it_lists(): void
    {
        $role = new PolicyRole(['gpt-4o', 'gpt-4o-mini'], 4096, []);

        self::assertTrue($role->allowsModel('gpt-4o-mini'));
        self::assertFalse($role->allowsModel('gpt-4-turbo'));
    }

    /** @param list<string> $tools */
    #[Test]
    #[DataProvider('toolPermissions')]
    public function a_role_allows_a_tool_only_when_it_is_listed_or_the_wildcard_is(
        array $tools,
        string $requested,
        bool $expected,
    ): void {
        self::assertSame($expected, (new PolicyRole([], 0, $tools))->allowsTool($requested));
    }

    /** @return iterable<string, array{list<string>, string, bool}> */
    public static function toolPermissions(): iterable
    {
        yield 'listed by name' => [['web_search', 'code_interpreter'], 'web_search', true];
        yield 'not listed' => [['web_search'], 'delete_files', false];
        yield 'wildcard allows anything' => [[PolicyRole::WILDCARD_TOOL], 'delete_files', true];
        yield 'empty list allows nothing' => [[], 'web_search', false];
    }

    #[Test]
    public function only_a_wildcard_role_short_circuits_the_whole_tool_check(): void
    {
        self::assertTrue((new PolicyRole([], 0, ['*']))->allowsAnyTool());
        self::assertFalse((new PolicyRole([], 0, ['web_search']))->allowsAnyTool());
    }

    #[Test]
    public function only_the_block_action_makes_the_pii_rules_refuse_a_request(): void
    {
        self::assertTrue((new PiiPolicy(PiiAction::Block, []))->blocks());
        self::assertFalse((new PiiPolicy(PiiAction::Redact, []))->blocks());
        self::assertFalse((new PiiPolicy(PiiAction::Warn, []))->blocks());
    }

    #[Test]
    public function the_firewall_sees_command_patterns_before_attack_patterns_in_file_order(): void
    {
        $safety = new ContentSafetyPolicy(
            true,
            [new NamedPattern('destructive_shell', 'rm -rf')],
            [new NamedPattern('sql_injection_payload', 'union select')],
        );

        self::assertSame(
            ['destructive_shell', 'sql_injection_payload'],
            array_map(static fn (NamedPattern $p): string => $p->name, $safety->securityPatterns()),
        );
    }

    #[Test]
    public function a_content_safety_section_with_no_patterns_contributes_none(): void
    {
        self::assertSame([], (new ContentSafetyPolicy(false))->securityPatterns());
    }

    #[Test]
    public function the_encryption_section_is_optional(): void
    {
        $controls = new PolicyControls(new EuAiActPolicy(true, 365), new RateLimitPolicy(60_000, 60));

        self::assertNull($controls->encryption);
    }

    #[Test]
    public function the_encryption_section_carries_both_halves_of_the_posture(): void
    {
        $encryption = new EncryptionPolicy(
            new InTransitEncryptionPolicy(EnforcementAction::Block, true, false, true),
            new AtRestEncryptionPolicy(EnforcementAction::Notify, true),
        );

        self::assertSame(EnforcementAction::Block, $encryption->inTransit->action);
        self::assertTrue($encryption->inTransit->requireTlsUpstream);
        self::assertFalse($encryption->inTransit->requireTlsForAgentConnections);
        self::assertTrue($encryption->inTransit->allowInsecureLoopback);
        self::assertSame(EnforcementAction::Notify, $encryption->atRest->action);
        self::assertTrue($encryption->atRest->requireEncryptedAuditLogs);
    }

    /** @param array<string, PolicyRole> $roles */
    private static function policy(array $roles = []): Policy
    {
        return new Policy(
            '1.0',
            $roles,
            new PolicyGuards(new PiiPolicy(PiiAction::Block, []), new ContentSafetyPolicy(true)),
            new PolicyControls(new EuAiActPolicy(true, 365), new RateLimitPolicy(60_000, 60)),
        );
    }
}
