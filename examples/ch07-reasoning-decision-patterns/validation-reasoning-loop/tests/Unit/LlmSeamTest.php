<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Unit;

use AgenticAi\Ch07\ValidationReasoningLoop\LlmProposer;
use AgenticAi\Ch07\ValidationReasoningLoop\Rejection;
use AgenticAi\Ch07\ValidationReasoningLoop\RejectionReason;
use AgenticAi\Ch07\ValidationReasoningLoop\ScriptedProposer;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\StubLlm;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/StubLlm.php';

/**
 * The offline-fallback invariant of the LLM seam.
 *
 * This has no TypeScript counterpart — the original exercises its fallback only
 * implicitly. It pins the house rule every example in this repository must
 * satisfy: **key absent -> the deterministic offline path; key present but the
 * call fails -> the SAME offline path**, never a raised exception and never a
 * leaked provider error.
 */
final class LlmSeamTest extends TestCase
{
    public function testTheProposerFallsBackToTheFirstScriptedPlanWithoutAKey(): void
    {
        $plan = (new LlmProposer(new StubLlm(null, live: false)))->propose('test goal', null);

        self::assertSame(ScriptedProposer::SCRIPTED_PLANS[0], $plan);
    }

    public function testAProviderFailureDegradesToTheSameScriptedPlan(): void
    {
        // A live seam whose call failed returns null, exactly like the offline
        // arm — that identity is the whole point of the invariant.
        $plan = (new LlmProposer(new StubLlm(null, live: true)))
            ->propose('test goal', new Rejection(RejectionReason::SchemaInvalid));

        self::assertSame(ScriptedProposer::SCRIPTED_PLANS[0], $plan);
    }

    public function testUnparseableModelOutputAlsoFallsBack(): void
    {
        $plan = (new LlmProposer(new StubLlm('I am afraid I cannot do that')))->propose('test goal', null);

        self::assertSame(ScriptedProposer::SCRIPTED_PLANS[0], $plan);
    }

    public function testAParsedModelPlanIsReturnedVerbatimForTheSchemaGateToJudge(): void
    {
        $candidate = ['steps' => [['id' => 'm1', 'tool' => 'search', 'args' => [], 'evidence' => ['doc-A']]]];
        $llm = new StubLlm((string) json_encode($candidate));

        self::assertSame($candidate, (new LlmProposer($llm))->propose('test goal', null));
    }

    public function testTheRefusalReasonIsPutInFrontOfTheModelOnTheNextAttempt(): void
    {
        $llm = new StubLlm(null);

        (new LlmProposer($llm))->propose('test goal', new Rejection(RejectionReason::MissingEvidence, 's2'));

        self::assertStringContainsString('rejected: missing-evidence (step s2)', $llm->userPrompts[0]);
        self::assertStringContainsString('Goal: test goal', $llm->userPrompts[0]);
        self::assertStringContainsString('Required tools (must appear)', $llm->systemPrompts[0]);
    }

    public function testTheFirstAttemptSaysSoRatherThanInventingAPriorRejection(): void
    {
        $llm = new StubLlm(null);

        (new LlmProposer($llm))->propose('test goal', null);

        self::assertStringContainsString('This is your first attempt.', $llm->userPrompts[0]);
    }
}
