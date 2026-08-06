<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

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
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\RateLimitPolicy;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\Config;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Config\ConfigLoader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\EncryptionPolicyValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/encryption-policy-validator.test.ts`.
 *
 * Some controls cannot be enforced from inside the process — whether the audit
 * disk is encrypted, whether ingress really is HTTPS — so the policy demands an
 * *attestation* and `action: block` turns a missing one into a refusal to start.
 * That is the difference between a check and a claim, and both are asserted.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") building a policy means
 * naming every value object it is composed of — that is the point of the type.
 */
final class EncryptionPolicyValidatorTest extends TestCase
{
    #[Test]
    public function it_blocks_a_plaintext_upstream_with_no_loopback_exception(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['UPSTREAM_URL' => 'http://example.com']),
            self::policy(),
        );

        self::assertFalse($assessment->isCompliant());
        self::assertSame(
            ['Encryption in transit violation: upstream http://example.com must use HTTPS.'],
            $assessment->errors(),
        );
    }

    #[Test]
    public function it_only_warns_about_a_plaintext_loopback_upstream(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['UPSTREAM_URL' => 'http://localhost:11434', 'AUDIT_LOG_ENCRYPTED_AT_REST' => 'true']),
            self::policy(),
        );

        self::assertTrue($assessment->isCompliant());
        self::assertSame(
            ['Encryption in transit warning: upstream http://localhost:11434 uses plaintext'
                . ' loopback transport under an explicit local-development exception.'],
            $assessment->warnings(),
        );
    }

    #[Test]
    public function a_loopback_upstream_is_still_blocked_when_the_exception_is_switched_off(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['UPSTREAM_URL' => 'http://127.0.0.1:11434']),
            self::policy(inTransit: new InTransitEncryptionPolicy(EnforcementAction::Block, true, false, false)),
        );

        self::assertStringContainsString('must use HTTPS', $assessment->errors()[0]);
    }

    #[Test]
    public function an_https_upstream_raises_nothing_at_all(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['AUDIT_LOG_ENCRYPTED_AT_REST' => 'true']),
            self::policy(),
        );

        self::assertSame([], $assessment->errors());
        self::assertSame([], $assessment->warnings());
    }

    #[Test]
    public function it_warns_when_encryption_at_rest_is_not_attested(): void
    {
        $assessment = EncryptionPolicyValidator::assess(self::config(), self::policy());

        self::assertTrue($assessment->isCompliant());
        self::assertStringContainsString('AUDIT_LOG_ENCRYPTED_AT_REST', $assessment->warnings()[0]);
    }

    #[Test]
    public function the_same_missing_attestation_stops_the_proxy_when_the_policy_says_block(): void
    {
        // One code path, two deployments: a laptop and a regulated cluster.
        $assessment = EncryptionPolicyValidator::assess(
            self::config(),
            self::policy(atRest: new AtRestEncryptionPolicy(EnforcementAction::Block, true)),
        );

        self::assertFalse($assessment->isCompliant());
        self::assertStringContainsString('AUDIT_LOG_ENCRYPTED_AT_REST', $assessment->errors()[0]);
    }

    #[Test]
    public function it_blocks_when_agent_transport_tls_is_required_but_not_attested(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['AUDIT_LOG_ENCRYPTED_AT_REST' => 'true']),
            self::policy(inTransit: new InTransitEncryptionPolicy(EnforcementAction::Block, true, true, true)),
        );

        self::assertStringContainsString('AGENT_TLS_TERMINATED', $assessment->errors()[0]);
    }

    #[Test]
    public function attesting_that_a_reverse_proxy_terminates_tls_satisfies_the_control(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['AGENT_TLS_TERMINATED' => 'true', 'AUDIT_LOG_ENCRYPTED_AT_REST' => 'true']),
            self::policy(inTransit: new InTransitEncryptionPolicy(EnforcementAction::Block, true, true, true)),
        );

        self::assertSame([], $assessment->errors());
        self::assertSame([], $assessment->warnings());
    }

    #[Test]
    public function a_native_https_listener_satisfies_the_control_too(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config([
                'TLS_KEY_FILE' => './dev-key.pem',
                'TLS_CERT_FILE' => './dev-cert.pem',
                'AUDIT_LOG_ENCRYPTED_AT_REST' => 'true',
            ]),
            self::policy(inTransit: new InTransitEncryptionPolicy(EnforcementAction::Block, true, true, true)),
        );

        self::assertSame([], $assessment->errors());
    }

    #[Test]
    public function a_policy_with_no_encryption_section_finds_nothing_to_enforce(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['UPSTREAM_URL' => 'http://example.com']),
            self::policy(encryption: false),
        );

        self::assertTrue($assessment->isCompliant());
        self::assertSame([], $assessment->warnings());
    }

    #[Test]
    public function a_policy_that_requires_no_upstream_tls_accepts_a_plaintext_upstream(): void
    {
        $assessment = EncryptionPolicyValidator::assess(
            self::config(['UPSTREAM_URL' => 'http://example.com', 'AUDIT_LOG_ENCRYPTED_AT_REST' => 'true']),
            self::policy(inTransit: new InTransitEncryptionPolicy(EnforcementAction::Block, false, false, true)),
        );

        self::assertSame([], $assessment->errors());
        self::assertSame([], $assessment->warnings());
    }

    /** @param array<string, string> $overrides */
    private static function config(array $overrides = []): Config
    {
        return ConfigLoader::fromEnvironment([
            'UPSTREAM_URL' => 'https://api.openai.com',
            'UPSTREAM_API_KEY' => 'test-key',
            'JWT_SECRET' => 'test-secret',
            ...$overrides,
        ]);
    }

    private static function policy(
        ?InTransitEncryptionPolicy $inTransit = null,
        ?AtRestEncryptionPolicy $atRest = null,
        bool $encryption = true,
    ): Policy {
        $section = $encryption ? new EncryptionPolicy(
            $inTransit ?? new InTransitEncryptionPolicy(EnforcementAction::Block, true, false, true),
            $atRest ?? new AtRestEncryptionPolicy(EnforcementAction::Notify, true),
        ) : null;

        return new Policy(
            '1.0',
            [],
            new PolicyGuards(new PiiPolicy(PiiAction::Block, []), new ContentSafetyPolicy(true)),
            new PolicyControls(new EuAiActPolicy(true, 365), new RateLimitPolicy(60_000, 60), $section),
        );
    }
}
