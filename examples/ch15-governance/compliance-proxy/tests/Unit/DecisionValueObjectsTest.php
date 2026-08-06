<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\AuditAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreakerState;
use AgenticAi\Ch15\ComplianceProxy\Domain\FirewallVerdict;
use AgenticAi\Ch15\ComplianceProxy\Domain\PipelineResult;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyResult;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The small decision types the guards speak in.
 *
 * Each has exactly two legal shapes, and the named constructors are what make a
 * third one unrepresentable — a forwarded result with a refusal reason cannot be
 * built.
 */
final class DecisionValueObjectsTest extends TestCase
{
    #[Test]
    public function a_forwarded_result_answers_two_hundred_with_nothing_to_explain(): void
    {
        $result = PipelineResult::forwarded();

        self::assertFalse($result->isBlocked());
        self::assertSame(AuditAction::Forwarded, $result->action);
        self::assertSame(200, $result->statusCode);
        self::assertNull($result->reason);
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function a_blocked_result_carries_the_status_the_adapter_must_answer_with(): void
    {
        $violations = [new PolicyViolation('PII detected: [email]')];
        $result = PipelineResult::blocked(403, 'Policy violation: PII detected: [email]', $violations);

        self::assertTrue($result->isBlocked());
        self::assertSame(AuditAction::Blocked, $result->action);
        self::assertSame(403, $result->statusCode);
        self::assertSame('Policy violation: PII detected: [email]', $result->reason);
        self::assertSame($violations, $result->violations);
    }

    #[Test]
    public function an_allowed_policy_result_has_no_violations(): void
    {
        $result = PolicyResult::allowed();

        self::assertTrue($result->allowed);
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function an_empty_violation_list_is_itself_the_allow_decision(): void
    {
        // `from([])` is how the engine says "every check passed" without a
        // separate flag that could disagree with the list.
        self::assertTrue(PolicyResult::from([])->allowed);
    }

    #[Test]
    public function any_violation_at_all_makes_the_policy_result_a_refusal(): void
    {
        $result = PolicyResult::from([new PolicyViolation('Tool "delete_files" not allowed for role')]);

        self::assertFalse($result->allowed);
        self::assertCount(1, $result->violations);
    }

    #[Test]
    public function violations_render_as_the_message_strings_the_http_body_shows(): void
    {
        self::assertSame(
            ['first', 'second'],
            PolicyViolation::messages([new PolicyViolation('first'), new PolicyViolation('second')]),
        );
    }

    #[Test]
    public function an_allowing_firewall_verdict_has_no_reason_to_give(): void
    {
        $verdict = FirewallVerdict::allow();

        self::assertTrue($verdict->allowed);
        self::assertNull($verdict->reason);
    }

    #[Test]
    public function a_blocking_firewall_verdict_always_explains_itself(): void
    {
        $verdict = FirewallVerdict::block('Blocked by semantic firewall: matched injection pattern "jailbreak"');

        self::assertFalse($verdict->allowed);
        self::assertSame(
            'Blocked by semantic firewall: matched injection pattern "jailbreak"',
            $verdict->reason,
        );
    }

    #[Test]
    public function the_breaker_state_answers_the_one_question_the_pipeline_asks(): void
    {
        self::assertTrue(CircuitBreakerState::Open->isOpen());
        self::assertFalse(CircuitBreakerState::Closed->isOpen());
    }

    #[Test]
    public function the_on_disk_enum_values_are_the_typescript_spellings(): void
    {
        self::assertSame('closed', CircuitBreakerState::Closed->value);
        self::assertSame('open', CircuitBreakerState::Open->value);
        self::assertSame('forwarded', AuditAction::Forwarded->value);
        self::assertSame('blocked', AuditAction::Blocked->value);
    }
}
