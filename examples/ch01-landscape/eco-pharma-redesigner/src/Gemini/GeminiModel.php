<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\MalformedResponseException;
use Gemini\Contracts\ClientContract;
use Gemini\Data\Blob;
use Gemini\Data\GenerationConfig;
use Gemini\Enums\MimeType;
use Gemini\Enums\ResponseMimeType;
use Gemini\Responses\GenerativeModel\GenerateContentResponse;

/**
 * The live arm of the seam: one `:generateContent` call through
 * [`google-gemini-php/client`](https://github.com/google-gemini-php/client).
 *
 * There is no *official* Google PHP SDK, but a maintained community client
 * exists, so this example adopts it rather than hand-rolling HTTP (alternatives
 * are listed in [`awesome-ai-php`](https://github.com/andreibesleaga/awesome-ai-php)).
 * What is left here is only the adapter: map a {@see GenerateRequest} onto the
 * library's `generativeModel()->withGenerationConfig()->generateContent()`, and
 * narrow the hydrated response back to a decoded JSON object.
 *
 * The client arrives as `ClientContract`, not a concrete class, so tests drive
 * this with the library's own `Gemini\Testing\ClientFake` and the suite never
 * opens a socket.
 */
final readonly class GeminiModel implements StructuredModel
{
    /** The TypeScript original's model: `google('gemini-2.5-flash-lite')`. */
    public const string DEFAULT_MODEL = 'gemini-2.5-flash-lite';

    public function __construct(
        private ClientContract $client,
        private string $model = self::DEFAULT_MODEL,
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function generate(GenerateRequest $request): array
    {
        $response = $this->client
            ->generativeModel($this->model)
            ->withGenerationConfig(new GenerationConfig(
                // JSON mime type + responseSchema is what constrains the model
                // at generation time; `SchemaParser` still validates the result.
                responseMimeType: ResponseMimeType::APPLICATION_JSON,
                responseSchema: $request->schema->responseSchema(),
            ))
            ->generateContent($this->parts($request));

        return $this->decode($response);
    }

    /**
     * Prompt first, then the photo as an inline base64 part — the one-shot
     * multimodal call Chapter 1 describes, not a separate upload step.
     *
     * The parts go up as a single array argument so they land in one `user`
     * Content; `Data\Blob` is the library's inline-image type and does the
     * base64 framing (`inlineData.mimeType` + `inlineData.data`) itself.
     *
     * @return list<string|Blob>
     */
    private function parts(GenerateRequest $request): array
    {
        $parts = [$request->prompt];
        if ($request->image !== null) {
            $parts[] = new Blob(mimeType: MimeType::IMAGE_PNG, data: base64_encode($request->image));
        }

        return $parts;
    }

    /** @return array<string, mixed> */
    private function decode(GenerateContentResponse $response): array
    {
        try {
            /** @var mixed $object */
            $object = json_decode($this->text($response), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new MalformedResponseException("Gemini response was not JSON: {$e->getMessage()}", 0, $e);
        }

        if (!is_array($object)) {
            throw new MalformedResponseException('Gemini returned JSON that is not an object.');
        }

        $out = [];
        foreach ($object as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /**
     * Concatenate the candidate's text parts.
     *
     * `GenerateContentResponse::text()` is the library's quick accessor, but it
     * raises a `ValueError` for any candidate that is not exactly one text part
     * — and long JSON does arrive split across parts. So walk `parts()` and
     * join, translating the library's `ValueError` (no candidate at all: a
     * safety block, an empty response) into this example's typed exception.
     */
    private function text(GenerateContentResponse $response): string
    {
        try {
            $parts = $response->parts();
        } catch (\ValueError $e) {
            throw new MalformedResponseException(
                "Gemini response carried no candidate content: {$e->getMessage()}",
                0,
                $e,
            );
        }

        $text = '';
        foreach ($parts as $part) {
            $text .= $part->text ?? '';
        }

        if ($text === '') {
            throw new MalformedResponseException('Gemini candidate carried no text part.');
        }

        return $text;
    }
}
