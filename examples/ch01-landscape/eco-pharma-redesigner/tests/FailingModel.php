<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner;

use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GenerateRequest;
use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\StructuredModel;

/** A model whose every call throws — stands in for an expired key or a proxy. */
final readonly class FailingModel implements StructuredModel
{
    public function isLive(): bool
    {
        return true;
    }

    public function generate(GenerateRequest $request): array
    {
        throw new \RuntimeException("simulated transport failure for {$request->schema->value}");
    }
}
