<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

/**
 * The LLM seam: ask for a JSON object matching a schema, optionally showing an
 * image. Three implementations sit behind it — {@see GeminiModel} (the adapter
 * over `google-gemini-php/client`), {@see CannedModel} (the fixture replay) and
 * {@see SafeModel} (real call with the fixture as a safety net).
 *
 * It returns a decoded array rather than a typed DTO on purpose: transport
 * produces JSON, and `SchemaParser` is what turns JSON into a contract. Keeping
 * those two jobs apart is why the offline path can share every line of
 * validation with the live one.
 */
interface StructuredModel
{
    /** @return array<string, mixed> the model's JSON object, decoded but not yet validated */
    public function generate(GenerateRequest $request): array;

    /** true = talking to real Gemini; false = replaying the fixture. */
    public function isLive(): bool;
}
