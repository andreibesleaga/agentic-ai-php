<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidPolicyException;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\EnforcementAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\Policy\PiiAction;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy\PolicyFileLoader;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\Fixtures;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\TempFiles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The policy file is validated once, at startup, and every failure is fatal.
 *
 * A proxy that discovers halfway through a request that its rules are malformed
 * has already made a decision it cannot defend, so "refuse to boot" is the
 * correct behaviour and each message names the exact path that was wrong.
 */
final class PolicyFileLoaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = TempFiles::directory();
    }

    protected function tearDown(): void
    {
        TempFiles::remove($this->directory);
    }

    #[Test]
    public function it_loads_the_shared_fixture_policy_in_full(): void
    {
        $policy = Fixtures::policy();

        self::assertSame('1.0', $policy->version);
        self::assertSame(['researcher', 'writer'], array_keys($policy->roles));
        self::assertSame(4096, $policy->roles['researcher']->maxTokens);
        self::assertSame(['web_search', 'code_interpreter'], $policy->roles['researcher']->tools);
        self::assertSame(['*'], $policy->roles['writer']->tools);
    }

    #[Test]
    public function it_loads_the_guards_that_judge_a_request(): void
    {
        $guards = Fixtures::policy()->guards;

        self::assertSame(PiiAction::Block, $guards->pii->action);
        self::assertCount(4, $guards->pii->patterns);
        self::assertSame('email', $guards->pii->patterns[0]->name);
        self::assertTrue($guards->contentSafety->promptInjection);
        self::assertCount(4, $guards->contentSafety->blockedCommandPatterns);
        self::assertCount(4, $guards->contentSafety->blockedAttackPatterns);
    }

    #[Test]
    public function it_loads_the_controls_that_constrain_the_deployment(): void
    {
        $controls = Fixtures::policy()->controls;

        self::assertTrue($controls->euAiAct->transparencyHeaders);
        self::assertSame(365, $controls->euAiAct->logRetentionDays);
        self::assertSame(60_000, $controls->rateLimit->windowMs);
        self::assertSame(60, $controls->rateLimit->maxRequests);
        self::assertNotNull($controls->encryption);
        self::assertSame(EnforcementAction::Block, $controls->encryption->inTransit->action);
        self::assertSame(EnforcementAction::Notify, $controls->encryption->atRest->action);
    }

    #[Test]
    public function the_shipped_policy_and_the_test_fixture_differ_only_by_the_admin_role(): void
    {
        // Both files are byte-identical to the TypeScript original's, and the
        // fixture is the shipped file minus `admin` — exactly as upstream. A
        // suite that drifted from the policy the proxy actually ships would be
        // testing nothing.
        $shipped = PolicyFileLoader::load(dirname(__DIR__, 2) . '/policies.yml');
        $fixture = Fixtures::policy();

        self::assertSame(['researcher', 'writer', 'admin'], array_keys($shipped->roles));
        self::assertSame(['researcher', 'writer'], array_keys($fixture->roles));
        self::assertEquals($fixture->guards, $shipped->guards);
        self::assertEquals($fixture->controls, $shipped->controls);
    }

    #[Test]
    public function a_missing_policy_file_is_fatal(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('Policy file not found: ');

        PolicyFileLoader::load($this->directory . '/absent.yml');
    }

    #[Test]
    public function unparsable_yaml_is_fatal(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('Policy file is not valid YAML: ');

        PolicyFileLoader::load($this->write("version: \"1.0\"\n\t- broken\n"));
    }

    #[Test]
    public function a_yaml_file_that_is_not_a_mapping_is_fatal(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('Policy file does not contain a mapping: ');

        PolicyFileLoader::load($this->write("just a string\n"));
    }

    #[Test]
    public function a_missing_section_names_the_path_that_was_wrong(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('Invalid policy file: `pii` must be a mapping, got null');

        PolicyFileLoader::load($this->write("version: \"1.0\"\nroles: {}\n"));
    }

    #[Test]
    public function a_field_of_the_wrong_type_names_its_full_path(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('`roles.researcher.max_tokens` must be an integer, got string');

        PolicyFileLoader::load($this->write(<<<'YAML'
            version: "1.0"
            roles:
              researcher:
                allowed_models: ["gpt-4o"]
                max_tokens: "lots"
                tools: []
            YAML));
    }

    #[Test]
    public function a_typo_in_an_enforcement_action_is_loud_rather_than_silent(): void
    {
        // `action: blcok` must not quietly become "no enforcement".
        $this->expectException(InvalidPolicyException::class);
        $this->expectExceptionMessage('`pii.action` has unknown value "blcok"');

        PolicyFileLoader::load($this->write(self::minimalPolicy('blcok')));
    }

    #[Test]
    public function a_policy_file_without_an_encryption_section_still_loads(): void
    {
        // An older policy file simply leaves the posture check nothing to do.
        $policy = PolicyFileLoader::load($this->write(self::minimalPolicy('block')));

        self::assertNull($policy->controls->encryption);
        self::assertSame([], $policy->guards->contentSafety->securityPatterns());
    }

    private function write(string $yaml): string
    {
        $path = $this->directory . '/policies.yml';
        file_put_contents($path, $yaml);

        return $path;
    }

    private static function minimalPolicy(string $piiAction): string
    {
        return <<<YAML
            version: "1.0"
            roles: {}
            pii:
              action: {$piiAction}
              patterns: []
            content_safety:
              prompt_injection: true
            eu_ai_act:
              transparency_headers: true
              log_retention_days: 365
            rate_limit:
              window_ms: 60000
              max_requests: 60
            YAML;
    }
}
