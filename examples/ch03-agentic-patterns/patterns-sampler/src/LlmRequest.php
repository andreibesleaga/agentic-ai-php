<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * One call to the model. `jsonMode` requests a JSON-object response
 * (`response_format: {type: "json_object"}` on the live provider); `model`
 * lets callers override the default tier per call (routing, evaluator-optimizer).
 */
final readonly class LlmRequest
{
    public function __construct(
        public string $system,
        public string $user,
        public ?string $model = null,
        public bool $jsonMode = false,
    ) {
    }
}
