<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use Gemini\Contracts\ClientContract;
use Gemini\Data\Blob;
use Gemini\Data\GoogleSearch;
use Gemini\Data\Tool;
use Gemini\Enums\MimeType;

/**
 * The live path — `google-gemini-php/client` with Google Search grounding
 * enabled, so section 5 of the analysis prompt can cite real literature
 * (ADR-002 in the TypeScript original).
 *
 * There is no *official* Google PHP SDK; this is the maintained community
 * client, and it adds zero packages on top of what this repository already
 * requires. The `ClientContract` is constructor-injected, which is what lets the
 * tests hand it `Gemini\Testing\ClientFake` and assert on real request shapes
 * without opening a socket.
 *
 * A plain transport: it does not catch anything. Degradation is
 * {@see SafeVisionModel}'s single job, one layer out.
 */
final readonly class GeminiVisionModel implements VisionModel
{
    /** The TypeScript original's default: `process.env.GEMINI_MODEL ?? "gemini-2.5-pro"`. */
    public const string DEFAULT_MODEL = 'gemini-2.5-pro';

    public function __construct(
        private ClientContract $client,
        private string $model = self::DEFAULT_MODEL,
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function generate(string $prompt, ?ImagePart $image = null): string
    {
        $model = $this->client
            ->generativeModel($this->model)
            ->withTool(new Tool(googleSearch: GoogleSearch::from()));

        // Image part first, then the prompt — the same order as the TypeScript
        // original's `parts: [{ inlineData }, { text }]`.
        $response = $image instanceof ImagePart
            ? $model->generateContent($this->blob($image), $prompt)
            : $model->generateContent($prompt);

        return $response->text();
    }

    private function blob(ImagePart $image): Blob
    {
        return new Blob(
            mimeType: MimeType::from($image->mimeType),
            data: base64_encode($image->data),
        );
    }
}
