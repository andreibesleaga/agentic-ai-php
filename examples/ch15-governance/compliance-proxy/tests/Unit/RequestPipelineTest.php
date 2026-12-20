<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Application\PipelineDependencies;
use AgenticAi\Ch15\ComplianceProxy\Application\RequestPipeline;
use AgenticAi\Ch15\ComplianceProxy\Domain\AuditAction;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatMessage;
use AgenticAi\Ch15\ComplianceProxy\Domain\CircuitBreakerState;
use AgenticAi\Ch15\ComplianceProxy\Domain\FirewallVerdict;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyResult;
use AgenticAi\Ch15\ComplianceProxy\Domain\PolicyViolation;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\CallLog;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\FakeCircuitBreaker;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\FakeFirewall;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\FakePolicyEngine;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\Fixtures;
use AgenticAi\Tests\Ch15\ComplianceProxy\Support\RecordingAuditLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of `tests/unit/request-pipeline.test.ts`, plus the branches
 * the TypeScript suite leaves untested: the content-safety master switch, the
 * token budget recorded on a forward, and the firewall verdict with no reason.
 *
 * The assertions are about *state* — the decision returned and the record
 * handed to the logger — never "this collaborator was called". The one call
 * sequence that genuinely is the behaviour, guard order, is asserted as an
 * observed list.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") the pipeline is the one
 * class that touches every port, so its suite names every port too.
 */
final class RequestPipelineTest extends TestCase
{
    private CallLog $log;

    private RecordingAuditLogger $auditLogger;

    protected function setUp(): void
    {
        $this->log = new CallLog();
        $this->auditLogger = new RecordingAuditLogger();
    }

    #[Test]
    public function it_forwards_when_every_guard_passes(): void
    {
        $result = $this->pipeline()->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertSame(AuditAction::Forwarded, $result->action);
        self::assertSame(200, $result->statusCode);
        self::assertCount(1, $this->auditLogger->entries);
    }

    #[Test]
    public function it_consults_the_guards_in_the_order_breaker_firewall_policy(): void
    {
        $this->pipeline()->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        // The role's token cap is looked up last, only once every guard has passed.
        self::assertSame(['breaker', 'firewall', 'policy', 'ceiling'], $this->log->calls());
    }

    #[Test]
    public function it_blocks_with_503_when_the_circuit_breaker_is_open(): void
    {
        $result = $this->pipeline(breaker: CircuitBreakerState::Open)
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertTrue($result->isBlocked());
        self::assertSame(503, $result->statusCode);
        self::assertSame(
            'Circuit breaker is open — upstream temporarily unavailable',
            $result->reason,
        );
    }

    #[Test]
    public function an_open_breaker_costs_one_comparison_and_never_runs_a_regex(): void
    {
        $this->pipeline(breaker: CircuitBreakerState::Open)
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertSame(['breaker'], $this->log->calls());
    }

    #[Test]
    public function it_blocks_with_403_when_the_firewall_detects_injection(): void
    {
        $result = $this->pipeline(verdict: FirewallVerdict::block('Blocked: injection pattern'))
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertTrue($result->isBlocked());
        self::assertSame(403, $result->statusCode);
        self::assertSame('Blocked: injection pattern', $result->reason);
        self::assertSame(['Blocked: injection pattern'], PolicyViolation::messages($result->violations));
    }

    #[Test]
    public function an_injection_attempt_never_reaches_the_policy_engine(): void
    {
        $this->pipeline(verdict: FirewallVerdict::block('Blocked: injection pattern'))
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertSame(['breaker', 'firewall'], $this->log->calls());
    }

    #[Test]
    public function the_refusal_the_caller_sees_is_the_refusal_the_audit_log_stores(): void
    {
        // One string, two destinations. The TypeScript original builds the
        // violation separately from the reason, which lets them drift.
        $this->pipeline(verdict: FirewallVerdict::block('Blocked: injection pattern'))
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        $outcome = $this->auditLogger->lastInput()->outcome;

        self::assertSame('Blocked: injection pattern', $outcome->reason);
        self::assertSame(['Blocked: injection pattern'], PolicyViolation::messages($outcome->violations));
    }

    #[Test]
    public function it_skips_the_firewall_entirely_when_content_safety_is_disabled(): void
    {
        $result = $this->pipeline(
            verdict: FirewallVerdict::block('would have blocked'),
            contentSafetyEnabled: false,
        )->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertFalse($result->isBlocked());
        self::assertSame(['breaker', 'policy', 'ceiling'], $this->log->calls());
    }

    #[Test]
    public function it_blocks_with_403_and_joins_the_reasons_when_the_policy_engine_rejects(): void
    {
        $result = $this->pipeline(policy: PolicyResult::from([
            new PolicyViolation('Model not allowed'),
            new PolicyViolation('PII detected'),
        ]))->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        self::assertTrue($result->isBlocked());
        self::assertSame(403, $result->statusCode);
        self::assertSame('Policy violation: Model not allowed; PII detected', $result->reason);
        self::assertCount(2, $result->violations);
    }

    #[Test]
    public function it_writes_an_audit_record_even_when_the_request_is_blocked(): void
    {
        $this->pipeline(breaker: CircuitBreakerState::Open)
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{"model":"gpt-4o"}');

        self::assertCount(1, $this->auditLogger->entries);
        self::assertSame(AuditAction::Blocked, $this->auditLogger->lastInput()->outcome->action);
        self::assertSame('{"model":"gpt-4o"}', $this->auditLogger->entries[0]['body']);
    }

    #[Test]
    public function the_blocked_record_keeps_the_reason_and_the_violations(): void
    {
        $this->pipeline(policy: PolicyResult::from([new PolicyViolation('PII detected: [email]')]))
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{}');

        $outcome = $this->auditLogger->lastInput()->outcome;

        self::assertSame('Policy violation: PII detected: [email]', $outcome->reason);
        self::assertSame(['PII detected: [email]'], PolicyViolation::messages($outcome->violations));
    }

    #[Test]
    public function a_blocked_record_never_claims_a_token_budget_was_spent(): void
    {
        $body = new ChatCompletionRequest('gpt-4o', [new ChatMessage('user', 'Hello')], 256);

        $this->pipeline(breaker: CircuitBreakerState::Open)->process(Fixtures::claims(), $body, '{}');

        self::assertNull($this->auditLogger->lastInput()->tokenCount);
    }

    #[Test]
    public function a_forwarded_record_names_the_agent_the_model_and_the_token_budget(): void
    {
        $body = new ChatCompletionRequest('gpt-4o', [new ChatMessage('user', 'Hello')], 256);

        $this->pipeline()->process(Fixtures::claims(), $body, '{}');

        $input = $this->auditLogger->lastInput();

        self::assertSame('agent-001', $input->agentId);
        self::assertSame('gpt-4o', $input->model);
        self::assertSame(256, $input->tokenCount);
        self::assertSame(AuditAction::Forwarded, $input->outcome->action);
    }

    #[Test]
    public function a_request_without_max_tokens_is_forwarded_and_audited_with_the_role_limit(): void
    {
        $raw = '{"model":"gpt-4o","messages":[{"role":"user","content":"Hello"}]}';

        $result = $this->pipelineWithCeiling(50)->process(Fixtures::claims(), Fixtures::request('Hello'), $raw);

        self::assertSame('{"max_tokens":50,' . substr($raw, 1), $result->capped?->text);
        self::assertSame($result->capped?->text, $this->auditLogger->entries[0]['body']);
        self::assertSame(50, $this->auditLogger->lastInput()->tokenCount);
    }

    #[Test]
    public function a_blocked_request_is_audited_as_received_without_a_cap_lookup(): void
    {
        $result = $this->pipelineWithCeiling(50, FirewallVerdict::block('Blocked: injection pattern'))
            ->process(Fixtures::claims(), Fixtures::request('Hello'), '{"model":"gpt-4o"}');

        self::assertNull($result->capped);
        self::assertSame('{"model":"gpt-4o"}', $this->auditLogger->entries[0]['body']);
        self::assertNotContains('ceiling', $this->log->calls());
    }

    private function pipeline(
        CircuitBreakerState $breaker = CircuitBreakerState::Closed,
        ?FirewallVerdict $verdict = null,
        ?PolicyResult $policy = null,
        bool $contentSafetyEnabled = true,
    ): RequestPipeline {
        return new RequestPipeline(
            new FakeFirewall($verdict ?? FirewallVerdict::allow(), $this->log),
            new FakeCircuitBreaker($breaker, $this->log),
            new FakePolicyEngine($policy ?? PolicyResult::allowed(), $this->log),
            new PipelineDependencies($this->auditLogger, $contentSafetyEnabled),
        );
    }

    /** Every guard closed or allowing, except the firewall verdict a test chooses; the role allows `$ceiling` tokens. */
    private function pipelineWithCeiling(int $ceiling, ?FirewallVerdict $verdict = null): RequestPipeline
    {
        return new RequestPipeline(
            new FakeFirewall($verdict ?? FirewallVerdict::allow(), $this->log),
            new FakeCircuitBreaker(CircuitBreakerState::Closed, $this->log),
            new FakePolicyEngine(PolicyResult::allowed(), $this->log, $ceiling),
            new PipelineDependencies($this->auditLogger, true),
        );
    }
}
