<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Unit;

use AgenticAi\Ch06\ExperienceBuffer\ExperienceValidator;
use AgenticAi\Ch06\ExperienceBuffer\InvalidExperienceException;
use AgenticAi\Ch06\ExperienceBuffer\Outcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The hand-written schema, rule by rule — the PHP replacement for the
 * TypeScript original's `ExperienceSchema`.
 *
 * The TypeScript suite checks only two of these rules (`priority: -1` and
 * `outcome: "weird"`) because Zod is trusted for the rest. Here the schema *is*
 * this class, so each rule earns its own case.
 */
final class ExperienceValidatorTest extends TestCase
{
    /** @return array<string,mixed> a record that satisfies every rule */
    private static function valid(): array
    {
        return [
            'id' => 'exp-1',
            'state' => ['step' => 3],
            'action' => 'noop',
            'reward' => 0,
            'outcome' => 'success',
            'priority' => 1.0,
            'ts' => 1_700_000_000_000,
        ];
    }

    public function testItBuildsATypedRecordFromAValidArray(): void
    {
        $experience = (new ExperienceValidator())->validate(self::valid());

        self::assertSame('exp-1', $experience->id);
        self::assertSame(['step' => 3], $experience->state);
        self::assertSame('noop', $experience->action);
        self::assertSame(0.0, $experience->reward);
        self::assertSame(Outcome::Success, $experience->outcome);
        self::assertSame(1.0, $experience->priority);
        self::assertSame(1_700_000_000_000, $experience->ts);
        self::assertNull($experience->reflection);
    }

    public function testAJsonIntegerIsAcceptedWhereTheSchemaSaysNumber(): void
    {
        // JSON has one number type; PHP decodes 0 as int and 0.5 as float.
        $experience = (new ExperienceValidator())->validate(['reward' => 2, 'priority' => 3] + self::valid());

        self::assertSame(2.0, $experience->reward);
        self::assertSame(3.0, $experience->priority);
    }

    public function testAnEmptyStateObjectIsAccepted(): void
    {
        $experience = (new ExperienceValidator())->validate(['state' => []] + self::valid());

        self::assertSame([], $experience->state);
    }

    public function testAReflectionIsOptionalButMustBeAStringWhenPresent(): void
    {
        $experience = (new ExperienceValidator())->validate(['reflection' => 'remember this'] + self::valid());

        self::assertSame('remember this', $experience->reflection);
    }

    public function testItRejectsAnythingThatIsNotAnObject(): void
    {
        $this->expectException(InvalidExperienceException::class);
        $this->expectExceptionMessage('experience must be an object, got string');

        (new ExperienceValidator())->validate('nope');
    }

    /**
     * The two cases the TypeScript suite exercises, plus every other rule.
     *
     * @param array<string,mixed> $overrides
     */
    #[DataProvider('malformedRecords')]
    public function testItRejectsAMalformedRecord(array $overrides, string $expectedMessage): void
    {
        $this->expectException(InvalidExperienceException::class);
        $this->expectExceptionMessage($expectedMessage);

        (new ExperienceValidator())->validate($overrides + self::valid());
    }

    /** @return array<string,array{array<string,mixed>,string}> */
    public static function malformedRecords(): array
    {
        return [
            // --- ported from buffer.test.ts "Zod validation rejects malformed records"
            'negative priority' => [['priority' => -1], "field 'priority' must be >= 0"],
            'unknown outcome' => [['outcome' => 'weird'], "field 'outcome' must be \"success\" or \"failure\""],
            // --- the rules Zod enforced implicitly
            'missing id' => [['id' => null], "field 'id' must be string"],
            'non-string id' => [['id' => 42], "field 'id' must be string"],
            'non-string action' => [['action' => []], "field 'action' must be string"],
            'non-numeric reward' => [['reward' => 'lots'], "field 'reward' must be number"],
            'non-object state' => [['state' => 'flat'], "field 'state' must be object"],
            'non-numeric priority' => [['priority' => 'high'], "field 'priority' must be number"],
            'fractional ts' => [['ts' => 1.5], "field 'ts' must be integer"],
            'non-string reflection' => [['reflection' => 7], "field 'reflection' must be string or null"],
        ];
    }
}
