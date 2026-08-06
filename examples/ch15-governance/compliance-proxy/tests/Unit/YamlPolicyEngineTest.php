<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatMessage;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatTool;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Policy\YamlPolicyEngine;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\Fixtures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of `tests/unit/yaml-policy-engine.test.ts`, against the same shared
 * fixture policy: `researcher` may use `gpt-4o` up to 4096 tokens with two named
 * tools; `writer` may use only `gpt-4o-mini`, with any tool.
 *
 * The violation strings are asserted in full, not by substring — they are what
 * an agent's developer reads when a request is refused, and they are printed in
 * the book.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one policy rule per test, so a
 * failure names the rule that broke.
 */
final class YamlPolicyEngineTest extends TestCase
{
    #[Test]
    public function it_allows_a_request_that_matches_the_role(): void
    {
        $result = self::engine()->evaluate(Fixtures::claims(['researcher']), Fixtures::request('Hello'));

        self::assertTrue($result->allowed);
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function it_refuses_a_model_that_is_not_on_the_role_allowlist(): void
    {
        $result = self::engine()->evaluate(
            Fixtures::claims(['writer']),
            Fixtures::request('Hello', 'gpt-4o'),
        );

        self::assertFalse($result->allowed);
        self::assertSame(
            ['Model "gpt-4o" not allowed for role. Allowed: [gpt-4o-mini]'],
            PolicyViolation::messages($result->violations),
        );
    }

    #[Test]
    public function it_refuses_a_token_budget_above_the_role_ceiling(): void
    {
        $request = new ChatCompletionRequest('gpt-4o', [new ChatMessage('user', 'Hello')], 10_000);

        $result = self::engine()->evaluate(Fixtures::claims(['researcher']), $request);

        self::assertSame(
            ['max_tokens 10000 exceeds role limit of 4096'],
            PolicyViolation::messages($result->violations),
        );
    }

    #[Test]
    public function it_allows_a_token_budget_exactly_at_the_role_ceiling(): void
    {
        $request = new ChatCompletionRequest('gpt-4o', [new ChatMessage('user', 'Hello')], 4096);

        self::assertTrue(self::engine()->evaluate(Fixtures::claims(['researcher']), $request)->allowed);
    }

    #[Test]
    public function a_request_that_names_no_token_budget_cannot_exceed_one(): void
    {
        self::assertTrue(
            self::engine()->evaluate(Fixtures::claims(['researcher']), Fixtures::request('Hello'))->allowed,
        );
    }

    #[Test]
    public function it_refuses_a_tool_that_is_not_on_the_role_allowlist(): void
    {
        $request = new ChatCompletionRequest(
            'gpt-4o',
            [new ChatMessage('user', 'Hello')],
            null,
            [new ChatTool('function', 'delete_files')],
        );

        $result = self::engine()->evaluate(Fixtures::claims(['researcher']), $request);

        self::assertSame(
            ['Tool "delete_files" not allowed for role'],
            PolicyViolation::messages($result->violations),
        );
    }

    #[Test]
    public function it_reports_every_disallowed_tool_in_one_answer(): void
    {
        $request = new ChatCompletionRequest(
            'gpt-4o',
            [new ChatMessage('user', 'Hello')],
            null,
            [
                new ChatTool('function', 'web_search'),
                new ChatTool('function', 'delete_files'),
                new ChatTool('function', 'send_email'),
            ],
        );

        $result = self::engine()->evaluate(Fixtures::claims(['researcher']), $request);

        self::assertSame(
            ['Tool "delete_files" not allowed for role', 'Tool "send_email" not allowed for role'],
            PolicyViolation::messages($result->violations),
        );
    }

    #[Test]
    public function a_wildcard_role_may_ask_for_any_tool(): void
    {
        $request = new ChatCompletionRequest(
            'gpt-4o-mini',
            [new ChatMessage('user', 'Hello')],
            null,
            [new ChatTool('function', 'anything')],
        );

        self::assertTrue(self::engine()->evaluate(Fixtures::claims(['writer']), $request)->allowed);
    }

    #[Test]
    public function it_refuses_a_request_that_carries_an_email_address(): void
    {
        $result = self::engine()->evaluate(
            Fixtures::claims(['researcher']),
            Fixtures::request('Send to john@example.com'),
        );

        self::assertSame(['PII detected: [email]'], PolicyViolation::messages($result->violations));
    }

    #[Test]
    public function it_refuses_a_request_that_carries_a_social_security_number(): void
    {
        $result = self::engine()->evaluate(
            Fixtures::claims(['researcher']),
            Fixtures::request('SSN is 123-45-6789'),
        );

        self::assertSame(['PII detected: [ssn]'], PolicyViolation::messages($result->violations));
    }

    #[Test]
    public function it_names_each_pii_type_once_however_often_it_appears(): void
    {
        $result = self::engine()->evaluate(
            Fixtures::claims(['researcher']),
            Fixtures::request('Write to a@example.com and b@example.com'),
        );

        self::assertSame(['PII detected: [email]'], PolicyViolation::messages($result->violations));
    }

    #[Test]
    public function an_unknown_role_is_refused_on_its_own(): void
    {
        // With no role there is nothing to compare the request against, so the
        // engine returns immediately rather than reporting further detail.
        $result = self::engine()->evaluate(
            Fixtures::claims(['hacker']),
            Fixtures::request('Hello', 'gpt-4-turbo'),
        );

        self::assertSame(
            ['No matching role found for roles: [hacker]'],
            PolicyViolation::messages($result->violations),
        );
    }

    #[Test]
    public function it_collects_every_violation_of_a_thoroughly_bad_request(): void
    {
        $request = new ChatCompletionRequest(
            'gpt-4-turbo',
            [new ChatMessage('user', 'Email john@test.com')],
            50_000,
            [new ChatTool('function', 'delete_files')],
        );

        $result = self::engine()->evaluate(Fixtures::claims(['researcher']), $request);

        self::assertSame([
            'Model "gpt-4-turbo" not allowed for role. Allowed: [gpt-4o, gpt-4o-mini]',
            'max_tokens 50000 exceeds role limit of 4096',
            'Tool "delete_files" not allowed for role',
            'PII detected: [email]',
        ], PolicyViolation::messages($result->violations));
    }

    #[Test]
    public function the_engine_hands_back_the_policy_it_was_built_from(): void
    {
        // The composition root reads `content_safety` and `eu_ai_act` off the
        // same object, so one file read serves the whole stack.
        self::assertSame('1.0', self::engine()->policy()->version);
    }

    private static function engine(): YamlPolicyEngine
    {
        return new YamlPolicyEngine(Fixtures::policy());
    }
}
