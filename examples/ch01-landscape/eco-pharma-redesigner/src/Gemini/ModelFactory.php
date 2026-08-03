<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

use GuzzleHttp\Client as GuzzleClient;

/**
 * The edge: the one place that reads the environment and decides whether the
 * pipeline talks to Gemini or replays the fixture.
 *
 * Either `GOOGLE_API_KEY` or `GEMINI_API_KEY` flips it live — those are the
 * names Google's own clients read; `GOOGLE_API_KEY` wins when both are set.
 */
final readonly class ModelFactory
{
    public const KEY_VARS = ['GOOGLE_API_KEY', 'GEMINI_API_KEY'];

    public const MODEL_VAR = 'GEMINI_MODEL';

    public function __construct(private string $fixturePath)
    {
    }

    public function make(): StructuredModel
    {
        $key = $this->apiKey();
        if ($key === null) {
            return new CannedModel($this->fixturePath);
        }

        return new SafeModel(
            new GeminiClient(new GuzzleClient(), $key, $this->model()),
            new CannedModel($this->fixturePath),
        );
    }

    public function model(): string
    {
        $model = getenv(self::MODEL_VAR);

        return $model === false || $model === '' ? GeminiClient::DEFAULT_MODEL : $model;
    }

    private function apiKey(): ?string
    {
        foreach (self::KEY_VARS as $name) {
            $value = getenv($name);
            if ($value !== false && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
