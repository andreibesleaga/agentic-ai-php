<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

use AgenticAi\Ch01\EcoPharmaRedesigner\Schema;

/**
 * One structured generation: which contract to fill in, the prompt, and — for
 * the vision agent only — the packaging photo as raw bytes.
 */
final readonly class GenerateRequest
{
    /** @param string|null $image raw image bytes; sent as an inline base64 part */
    public function __construct(
        public Schema $schema,
        public string $prompt,
        public ?string $image = null,
    ) {
    }
}
