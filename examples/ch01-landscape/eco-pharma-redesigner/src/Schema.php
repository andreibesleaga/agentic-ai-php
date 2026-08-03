<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * Which contract an agent is asking the model to fill in.
 *
 * A backed enum with behaviour (PHP 8.1+): the case name identifies the stage,
 * `value` doubles as the key into `fixtures/analysis.json`, and
 * {@see responseSchema()} is the OpenAPI-subset schema Gemini accepts as
 * `responseSchema` — which constrains the model at generation time, the same
 * effect the TypeScript original gets from handing zod to `generateObject`.
 */
enum Schema: string
{
    case Vision = 'VisionOutput';
    case Esg = 'EsgOutput';
    case FinalReport = 'FinalReport';

    /** @return array<string, mixed> */
    public function responseSchema(): array
    {
        return match ($this) {
            self::Vision => $this->visionSchema(),
            self::Esg => $this->esgSchema(),
            self::FinalReport => $this->reportSchema(),
        };
    }

    /** @return array<string, mixed> */
    private function visionSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'currentMaterials' => [
                    'type' => 'ARRAY',
                    'description' => 'Materials visible in the packaging image',
                    'items' => ['type' => 'STRING'],
                ],
                'chemicalConstraints' => [
                    'type' => 'ARRAY',
                    'description' => 'Storage requirements from the text',
                    'items' => ['type' => 'STRING'],
                ],
            ],
            'required' => ['currentMaterials', 'chemicalConstraints'],
        ];
    }

    /** @return array<string, mixed> */
    private function esgSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'proposedAlternatives' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'material' => ['type' => 'STRING'],
                            'reasoning' => ['type' => 'STRING'],
                            'sustainabilityScore' => ['type' => 'NUMBER'],
                        ],
                        'required' => ['material', 'reasoning', 'sustainabilityScore'],
                    ],
                ],
            ],
            'required' => ['proposedAlternatives'],
        ];
    }

    /** @return array<string, mixed> */
    private function reportSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'originalState' => $this->visionSchema(),
                'rejectedProposals' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'material' => ['type' => 'STRING'],
                            'rejectionReason' => ['type' => 'STRING'],
                        ],
                        'required' => ['material', 'rejectionReason'],
                    ],
                ],
                'approvedRedesign' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'material' => ['type' => 'STRING'],
                        'justification' => ['type' => 'STRING'],
                    ],
                    'required' => ['material', 'justification'],
                ],
            ],
            'required' => ['originalState', 'rejectedProposals', 'approvedRedesign'],
        ];
    }
}
