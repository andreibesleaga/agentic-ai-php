<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Unit;

use AgenticAi\Ch07\ValidationReasoningLoop\InvalidPlanException;
use AgenticAi\Ch07\ValidationReasoningLoop\PlanParser;
use AgenticAi\Ch07\ValidationReasoningLoop\ScriptedProposer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The schema gate. There is no TypeScript counterpart because Zod is trusted to
 * enforce `PlanSchema`; writing the schema by hand means owning these cases.
 *
 * The first test is the load-bearing one: it pins the fact that **scripted plan
 * 1 is rejected as `schema-invalid`**, because `evidence` has a minimum length
 * of one. The TypeScript source once carried a comment claiming it was rejected
 * as `missing-evidence`; that was a documentation bug, since corrected upstream.
 */
final class PlanParserTest extends TestCase
{
    public function testScriptedPlanOneFailsTheSchemaGateOnItsEmptyEvidenceArray(): void
    {
        $this->expectException(InvalidPlanException::class);
        $this->expectExceptionMessage('every step must cite evidence');

        (new PlanParser())->parse(ScriptedProposer::SCRIPTED_PLANS[0]);
    }

    public function testScriptedPlansTwoAndThreeParseCleanly(): void
    {
        $parser = new PlanParser();

        self::assertCount(2, $parser->parse(ScriptedProposer::SCRIPTED_PLANS[1])->steps);
        self::assertCount(3, $parser->parse(ScriptedProposer::SCRIPTED_PLANS[2])->steps);
    }

    public function testItBuildsTypedStepsFromAWellFormedCandidate(): void
    {
        $plan = (new PlanParser())->parse(['steps' => [
            ['id' => 's1', 'tool' => 'search', 'args' => ['query' => 'topic'], 'evidence' => ['doc-A']],
        ]]);

        self::assertSame('s1', $plan->steps[0]->id);
        self::assertSame('search', $plan->steps[0]->tool);
        self::assertSame(['query' => 'topic'], $plan->steps[0]->args);
        self::assertSame(['doc-A'], $plan->steps[0]->evidence);
    }

    public function testItReportsTheDistinctToolsAPlanIntendsToCall(): void
    {
        $plan = (new PlanParser())->parse(ScriptedProposer::SCRIPTED_PLANS[2]);

        self::assertSame(['search', 'validate-evidence', 'draft'], $plan->tools());
    }

    #[DataProvider('malformedCandidates')]
    public function testItRejectsAMalformedCandidate(mixed $candidate, string $expectedMessage): void
    {
        $this->expectException(InvalidPlanException::class);
        $this->expectExceptionMessage($expectedMessage);

        (new PlanParser())->parse($candidate);
    }

    /** @return array<string,array{mixed,string}> */
    public static function malformedCandidates(): array
    {
        $step = ['id' => 's1', 'tool' => 'search', 'args' => [], 'evidence' => ['doc-A']];

        return [
            'not an object' => ['nope', 'plan must be an object, got string'],
            'no steps key' => [[], 'plan.steps must be a non-empty array'],
            'empty steps' => [['steps' => []], 'plan.steps must be a non-empty array'],
            'steps not an array' => [['steps' => 'x'], 'plan.steps must be a non-empty array'],
            'step not an object' => [['steps' => ['x']], 'step must be an object, got string'],
            'missing id' => [['steps' => [array_diff_key($step, ['id' => null])]], 'step.id must be a string'],
            'missing tool' => [['steps' => [array_diff_key($step, ['tool' => null])]], 'step.tool must be a string'],
            'args not an object' => [['steps' => [['args' => 'x'] + $step]], 'step.args must be an object'],
            'evidence missing' => [
                ['steps' => [array_diff_key($step, ['evidence' => null])]],
                'every step must cite evidence',
            ],
            'evidence not strings' => [['steps' => [['evidence' => [7]] + $step]], 'entries must be strings'],
        ];
    }
}
