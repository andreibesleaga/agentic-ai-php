<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\InvalidAnalysisException;

/**
 * The offline implementation: ignore the prompt, replay `fixtures/analysis.json`.
 *
 * One file holds all three stages of the canned run, keyed by
 * {@see \AgenticAi\Ch01\EcoPharmaRedesigner\Schema::value}, so the offline
 * pipeline tells one coherent story — pulp and PP get rejected, Alu-Alu
 * survives. Zero network, zero randomness, zero clock.
 */
final readonly class CannedModel implements StructuredModel
{
    public function __construct(private string $fixturePath)
    {
    }

    public function isLive(): bool
    {
        return false;
    }

    public function generate(GenerateRequest $request): array
    {
        $raw = file_get_contents($this->fixturePath);
        if ($raw === false) {
            throw new InvalidAnalysisException("Fixture {$this->fixturePath} could not be read.");
        }

        try {
            /** @var mixed $payload */
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidAnalysisException("Fixture {$this->fixturePath} is not valid JSON.", 0, $e);
        }

        $section = is_array($payload) ? ($payload[$request->schema->value] ?? null) : null;
        if (!is_array($section)) {
            throw new InvalidAnalysisException(
                "Fixture has no canned section for {$request->schema->value}.",
            );
        }

        $out = [];
        foreach ($section as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
