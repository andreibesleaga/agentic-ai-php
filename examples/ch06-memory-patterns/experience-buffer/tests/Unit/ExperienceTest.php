<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Unit;

use AgenticAi\Ch06\ExperienceBuffer\Experience;
use AgenticAi\Ch06\ExperienceBuffer\Outcome;
use PHPUnit\Framework\TestCase;

/**
 * The record itself: immutability, and the on-disk shape that keeps a
 * `buffer.json` written here readable by the TypeScript and Python versions.
 */
final class ExperienceTest extends TestCase
{
    private function experience(?string $reflection = null): Experience
    {
        return new Experience(
            id: 'exp-1',
            state: ['step' => 3],
            action: 'retry',
            reward: -1.0,
            outcome: Outcome::Failure,
            priority: 0.4,
            ts: 1_700_000_000_000,
            reflection: $reflection,
        );
    }

    public function testWithPriorityReturnsANewRecordAndLeavesTheOriginalAlone(): void
    {
        $original = $this->experience();
        $updated = $original->withPriority(0.9);

        self::assertSame(0.4, $original->priority);
        self::assertSame(0.9, $updated->priority);
        self::assertNotSame($original, $updated);
    }

    public function testWithPriorityCarriesEveryOtherFieldAcross(): void
    {
        $updated = $this->experience('keep me')->withPriority(0.9);

        self::assertSame('exp-1', $updated->id);
        self::assertSame(['step' => 3], $updated->state);
        self::assertSame('retry', $updated->action);
        self::assertSame(-1.0, $updated->reward);
        self::assertSame(Outcome::Failure, $updated->outcome);
        self::assertSame(1_700_000_000_000, $updated->ts);
        self::assertSame('keep me', $updated->reflection);
    }

    public function testTheOnDiskShapeKeepsTheTypeScriptFieldOrder(): void
    {
        $record = $this->experience('learned something')->toArray();

        self::assertSame(
            ['id', 'state', 'action', 'reward', 'outcome', 'reflection', 'priority', 'ts'],
            array_keys($record),
        );
    }

    public function testAnAbsentReflectionIsOmittedRatherThanWrittenAsNull(): void
    {
        // `JSON.stringify` drops an `undefined` property; this is what keeps the
        // three languages' files interchangeable.
        self::assertArrayNotHasKey('reflection', $this->experience()->toArray());
    }

    public function testTheOutcomeIsWrittenAsItsWireString(): void
    {
        self::assertSame('failure', $this->experience()->toArray()['outcome']);
    }

    public function testAnEmptyStateEncodesAsAnObjectNotAnArray(): void
    {
        $experience = new Experience('e', [], 'noop', 0.0, Outcome::Success, 1.0, 1);
        $json = json_encode($experience->toArray(), JSON_THROW_ON_ERROR);

        self::assertStringContainsString('"state":{}', $json);
    }
}
