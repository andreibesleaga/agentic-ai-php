<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Unit;

use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The response schemas Gemini is given. They constrain the model at generation
 * time, so they must stay in step with what `SchemaParser` validates on the way
 * back — these tests are what keep the two halves honest.
 */
final class SchemaTest extends TestCase
{
    #[DataProvider('provideSchemas')]
    public function testEverySchemaIsAnObjectWithRequiredFields(Schema $schema): void
    {
        $definition = $schema->responseSchema();

        self::assertSame('OBJECT', $definition['type']);
        self::assertNotSame([], $definition['required']);
    }

    #[DataProvider('provideSchemas')]
    public function testEveryRequiredFieldIsAlsoDeclaredAsAProperty(Schema $schema): void
    {
        $definition = $schema->responseSchema();

        self::assertIsArray($definition['properties']);
        foreach ($definition['required'] as $field) {
            self::assertArrayHasKey($field, $definition['properties']);
        }
    }

    public function testTheVisionSchemaAsksForTwoStringArrays(): void
    {
        $properties = Schema::Vision->responseSchema()['properties'];

        self::assertSame('ARRAY', $properties['currentMaterials']['type']);
        self::assertSame('STRING', $properties['currentMaterials']['items']['type']);
        self::assertSame('ARRAY', $properties['chemicalConstraints']['type']);
    }

    public function testTheEsgSchemaTypesTheScoreAsANumber(): void
    {
        $items = Schema::Esg->responseSchema()['properties']['proposedAlternatives']['items'];

        self::assertSame('NUMBER', $items['properties']['sustainabilityScore']['type']);
        self::assertSame(['material', 'reasoning', 'sustainabilityScore'], $items['required']);
    }

    public function testTheReportSchemaNestsTheVisionSchema(): void
    {
        $report = Schema::FinalReport->responseSchema();

        self::assertSame(Schema::Vision->responseSchema(), $report['properties']['originalState']);
    }

    public function testTheCaseValuesKeyTheCannedFixtureSections(): void
    {
        self::assertSame('VisionOutput', Schema::Vision->value);
        self::assertSame('EsgOutput', Schema::Esg->value);
        self::assertSame('FinalReport', Schema::FinalReport->value);
    }

    /** @return iterable<string, array{Schema}> */
    public static function provideSchemas(): iterable
    {
        // Listed explicitly rather than via Schema::cases(): enum case
        // constants are not a static *call*, so the ruleset stays satisfied.
        foreach ([Schema::Vision, Schema::Esg, Schema::FinalReport] as $case) {
            yield $case->value => [$case];
        }
    }
}
