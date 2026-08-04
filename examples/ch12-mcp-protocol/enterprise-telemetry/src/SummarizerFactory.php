<?php

declare(strict_types=1);

namespace AgenticAi\Ch12\EnterpriseTelemetry;

/**
 * Chooses which arm of the {@see TelemetrySummarizer} seam the server runs on.
 *
 * This is the only class that reads the provider environment. Everything below
 * it is handed a summariser and cannot tell which one it got — which is what
 * makes the offline path the default rather than a special case.
 */
final class SummarizerFactory
{
    public const string API_KEY_ENV_VAR = 'OPENROUTER_API_KEY';

    public const string MODEL_ENV_VAR = 'OPENROUTER_MODEL';

    public static function fromEnvironment(): TelemetrySummarizer
    {
        $offline = new TemplateSummarizer();
        $apiKey = self::env(self::API_KEY_ENV_VAR);
        if ($apiKey === null) {
            return $offline;
        }

        $sdk = \OpenAI::factory()
            ->withApiKey($apiKey)
            ->withBaseUri(OpenRouterSummarizer::OPENROUTER_BASE_URL)
            ->make();

        return new OpenRouterSummarizer(
            $sdk,
            $offline,
            self::env(self::MODEL_ENV_VAR) ?? OpenRouterSummarizer::DEFAULT_MODEL,
        );
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
