<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use Gemini;
use Gemini\Contracts\ClientContract;

/**
 * The one line that decides live or offline.
 *
 * Called once, at the entry point; the rest of the program only ever sees a
 * {@see VisionModel}. Either `GOOGLE_API_KEY` or `GEMINI_API_KEY` flips it live
 * — the names Google's own clients read, with `GOOGLE_API_KEY` winning when both
 * are set.
 *
 * The environment is read here and nowhere else, which is why every layer below
 * this one is testable without touching `getenv()`.
 */
final readonly class VisionModelFactory
{
    /** @var list<string> */
    public const array KEY_VARS = ['GOOGLE_API_KEY', 'GEMINI_API_KEY'];

    public const string MODEL_VAR = 'GEMINI_MODEL';

    /** @param array<string, string> $environment */
    public function __construct(private array $environment)
    {
    }

    public static function fromEnvironment(): self
    {
        $environment = [];
        foreach ([...self::KEY_VARS, self::MODEL_VAR] as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $environment[$name] = $value;
            }
        }

        return new self($environment);
    }

    public function make(?ClientContract $client = null): VisionModel
    {
        $key = $this->apiKey();
        if ($key === null) {
            return new OfflineVisionModel();
        }

        return new SafeVisionModel(
            new GeminiVisionModel($client ?? Gemini::client($key), $this->model()),
        );
    }

    public function hasKey(): bool
    {
        return $this->apiKey() !== null;
    }

    public function model(): string
    {
        return $this->environment[self::MODEL_VAR] ?? GeminiVisionModel::DEFAULT_MODEL;
    }

    private function apiKey(): ?string
    {
        foreach (self::KEY_VARS as $name) {
            $value = $this->environment[$name] ?? '';
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }
}
