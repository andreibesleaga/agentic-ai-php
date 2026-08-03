<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Validation;

/**
 * The research-brief contract, written once as data.
 *
 * This is the heart of lane A. In the TypeScript original a single zod schema
 * both *constrains* the model (it is compiled into the request) and *checks*
 * the reply. PHP has no zod, and the port plan's documented choice is a
 * hand-written validator rather than a new dependency — so the schema is a
 * rule list here, and the two uses read from the same list:
 *
 *   - {@see jsonSchema()} compiles it into `response_format.json_schema`;
 *   - {@see ResearchBriefValidator} walks it over the reply.
 *
 * One description, both ends of the boundary. They cannot drift.
 */
final class ResearchBriefSchema
{
    public const string NAME = 'ResearchBrief';

    /** Compiled into JSON Schema `description`s — the model's only hint about intent. */
    private const array DESCRIPTIONS = [
        'topic' => 'The research topic that was investigated.',
        'summary' => 'A concise 2-3 sentence summary of key findings.',
        'keyPoints' => 'Bullet-point list of the most important findings, 1-5 items.',
        'category' => 'The primary domain category of this research.',
        'confidenceScore' => 'Model confidence in the accuracy of this brief, 0.0-1.0.',
        'relatedTopics' => 'Up to 3 related topics worth investigating next.',
    ];

    /** @return list<Rule> */
    public function rules(): array
    {
        return [
            new Rule('topic', RuleType::Text, new Bounds(1)),
            new Rule('summary', RuleType::Text, new Bounds(10)),
            new Rule('keyPoints', RuleType::TextList, new Bounds(1, 5)),
            new Rule('category', RuleType::Enum, allowed: Category::wireValues()),
            new Rule('confidenceScore', RuleType::Number, new Bounds(0, 1)),
            new Rule('relatedTopics', RuleType::TextList, new Bounds(0, 3)),
        ];
    }

    /**
     * The `response_format.json_schema` payload for OpenAI structured output.
     *
     * Strict mode closes every object and requires every property, and rejects
     * the length/range keywords — so the bounds live in the validator only.
     * The constraint is dropped as a *hint*, never as a check: the model is
     * still told the field is a number, and the validator still proves it is
     * between 0 and 1.
     *
     * @return array{name: string, strict: true, schema: array<string, mixed>}
     */
    public function jsonSchema(): array
    {
        $properties = [];
        $required = [];
        foreach ($this->rules() as $rule) {
            $properties[$rule->field] = $this->property($rule);
            $required[] = $rule->field;
        }

        return [
            'name' => self::NAME,
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'description' => 'A structured research brief produced by the research agent.',
                'properties' => $properties,
                'required' => $required,
                'additionalProperties' => false,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function property(Rule $rule): array
    {
        $schema = match ($rule->type) {
            RuleType::Text, RuleType::Uuid => ['type' => 'string'],
            RuleType::Number => ['type' => 'number'],
            RuleType::Enum => ['type' => 'string', 'enum' => $rule->allowed],
            RuleType::TextList => ['type' => 'array', 'items' => ['type' => 'string']],
        };

        return [...$schema, 'description' => self::DESCRIPTIONS[$rule->field]];
    }
}
