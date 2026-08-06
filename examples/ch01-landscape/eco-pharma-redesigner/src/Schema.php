<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

use Gemini\Data\Schema as GeminiSchema;
use Gemini\Enums\DataType;

/**
 * Which contract an agent is asking the model to fill in.
 *
 * A backed enum with behaviour (PHP 8.1+): the case name identifies the stage,
 * `value` doubles as the key into `fixtures/analysis.json`, and
 * {@see responseSchema()} builds the client library's {@see GeminiSchema} —
 * the OpenAPI subset Gemini accepts as `responseSchema`, which constrains the
 * model at generation time, the same effect the TypeScript original gets from
 * handing zod to `generateObject`.
 *
 * The schema is expressed as the library's typed objects rather than a raw
 * array: `DataType::OBJECT` cannot be misspelled, and `google-gemini-php/client`
 * owns the single decision of how the shape serialises onto the wire.
 */
enum Schema: string
{
    case Vision = 'VisionOutput';
    case Esg = 'EsgOutput';
    case FinalReport = 'FinalReport';

    public function responseSchema(): GeminiSchema
    {
        return match ($this) {
            self::Vision => $this->visionSchema(),
            self::Esg => $this->esgSchema(),
            self::FinalReport => $this->reportSchema(),
        };
    }

    private function visionSchema(): GeminiSchema
    {
        return new GeminiSchema(
            type: DataType::OBJECT,
            properties: [
                'currentMaterials' => $this->stringList('Materials visible in the packaging image'),
                'chemicalConstraints' => $this->stringList('Storage requirements from the text'),
            ],
            required: ['currentMaterials', 'chemicalConstraints'],
        );
    }

    private function esgSchema(): GeminiSchema
    {
        return new GeminiSchema(
            type: DataType::OBJECT,
            properties: [
                'proposedAlternatives' => new GeminiSchema(
                    type: DataType::ARRAY,
                    items: new GeminiSchema(
                        type: DataType::OBJECT,
                        properties: [
                            'material' => new GeminiSchema(type: DataType::STRING),
                            'reasoning' => new GeminiSchema(type: DataType::STRING),
                            'sustainabilityScore' => new GeminiSchema(type: DataType::NUMBER),
                        ],
                        required: ['material', 'reasoning', 'sustainabilityScore'],
                    ),
                ),
            ],
            required: ['proposedAlternatives'],
        );
    }

    private function reportSchema(): GeminiSchema
    {
        return new GeminiSchema(
            type: DataType::OBJECT,
            properties: [
                'originalState' => $this->visionSchema(),
                'rejectedProposals' => new GeminiSchema(
                    type: DataType::ARRAY,
                    items: $this->stringObject(['material', 'rejectionReason']),
                ),
                'approvedRedesign' => $this->stringObject(['material', 'justification']),
            ],
            required: ['originalState', 'rejectedProposals', 'approvedRedesign'],
        );
    }

    private function stringList(string $description): GeminiSchema
    {
        return new GeminiSchema(
            type: DataType::ARRAY,
            description: $description,
            items: new GeminiSchema(type: DataType::STRING),
        );
    }

    /** @param list<string> $fields each becomes a required STRING property */
    private function stringObject(array $fields): GeminiSchema
    {
        $properties = [];
        foreach ($fields as $field) {
            $properties[$field] = new GeminiSchema(type: DataType::STRING);
        }

        return new GeminiSchema(type: DataType::OBJECT, properties: $properties, required: $fields);
    }
}
