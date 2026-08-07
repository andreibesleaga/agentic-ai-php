<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

use Gemini\Contracts\ClientContract;
use Gemini\Factory;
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
    public const array KEY_VARS = ['GOOGLE_API_KEY', 'GEMINI_API_KEY'];

    public const string MODEL_VAR = 'GEMINI_MODEL';

    /** Guzzle defaults to no timeout at all; a book example must not hang. */
    private const int TIMEOUT_SECONDS = 60;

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
            new GeminiModel($this->client($key), $this->model()),
            new CannedModel($this->fixturePath),
        );
    }

    public function model(): string
    {
        $model = getenv(self::MODEL_VAR);

        return $model === false || $model === '' ? GeminiModel::DEFAULT_MODEL : $model;
    }

    /**
     * The client library's own builder. It puts the key in the `x-goog-api-key`
     * header rather than the query string, so it never lands in a proxy or an
     * access log. The PSR-18 client is passed explicitly instead of letting
     * `php-http/discovery` find one, so the timeout above is ours.
     */
    private function client(string $key): ClientContract
    {
        return (new Factory())
            ->withApiKey($key)
            ->withHttpClient(new GuzzleClient(['timeout' => self::TIMEOUT_SECONDS]))
            ->make();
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
