<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Unit;

use AgenticAi\Ch05\MemoryData\Validation\ResearchBriefSchema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The other half of lane A's job: the rule list compiled into the JSON Schema
 * that constrains the model. The TypeScript original gets this for free from
 * zod, so there is no case to port — these tests exist because the PHP port
 * writes the compiler by hand and the reader deserves proof it is right.
 */
final class ResearchBriefSchemaTest extends TestCase
{
    private ResearchBriefSchema $schema;

    protected function setUp(): void
    {
        $this->schema = new ResearchBriefSchema();
    }

    #[Test]
    public function it_emits_a_strict_closed_object_schema(): void
    {
        $payload = $this->schema->jsonSchema();

        self::assertSame('ResearchBrief', $payload['name']);
        self::assertTrue($payload['strict']);
        self::assertSame('object', $payload['schema']['type']);
        self::assertFalse($payload['schema']['additionalProperties']);
    }

    #[Test]
    public function strict_mode_requires_every_property_including_the_defaulted_one(): void
    {
        // OpenAI's strict structured-output mode has no notion of a default, so
        // relatedTopics is required on the wire even though the validator
        // treats it as optional. The default lives in the checker, not here.
        $schema = $this->schema->jsonSchema()['schema'];

        self::assertSame(array_keys($schema['properties']), $schema['required']);
        self::assertContains('relatedTopics', $schema['required']);
    }

    #[Test]
    public function it_maps_every_rule_type_onto_a_json_schema_type(): void
    {
        $properties = $this->schema->jsonSchema()['schema']['properties'];

        self::assertSame('string', $properties['topic']['type']);
        self::assertSame('number', $properties['confidenceScore']['type']);
        self::assertSame('array', $properties['keyPoints']['type']);
        self::assertSame(['type' => 'string'], $properties['keyPoints']['items']);
        self::assertSame('string', $properties['category']['type']);
        self::assertSame(
            ['technology', 'science', 'business', 'other'],
            $properties['category']['enum'],
        );
    }

    #[Test]
    public function every_property_carries_the_description_the_model_reads(): void
    {
        $properties = $this->schema->jsonSchema()['schema']['properties'];

        foreach ($properties as $field => $property) {
            self::assertArrayHasKey('description', $property, "{$field} has no description");
            self::assertNotSame('', $property['description']);
        }
    }

    #[Test]
    public function it_omits_the_keywords_strict_mode_rejects(): void
    {
        // minLength / maximum / maxItems are dropped as *hints*; the validator
        // still enforces every one of them on the reply.
        $encoded = json_encode($this->schema->jsonSchema());

        self::assertIsString($encoded);
        foreach (['minLength', 'maxLength', 'minimum', 'maximum', 'minItems', 'maxItems'] as $keyword) {
            self::assertStringNotContainsString($keyword, $encoded);
        }
    }

    #[Test]
    public function the_rule_list_and_the_schema_describe_the_same_fields(): void
    {
        $fields = array_map(static fn (object $rule): string => $rule->field, $this->schema->rules());

        self::assertSame($fields, array_keys($this->schema->jsonSchema()['schema']['properties']));
    }
}
