<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

use AgenticAi\Ch01\EcoPharmaRedesigner\Exception\MalformedResponseException;
use GuzzleHttp\ClientInterface;

/**
 * The vendored Gemini micro-client: one `:generateContent` call, and nothing
 * else.
 *
 * It implements exactly the surface this example needs — a text part, an
 * optional inline base64 image part, and JSON-constrained output via
 * `responseSchema`. A teaching artifact, not an SDK: no streaming, no file
 * upload, no function calling, no retries.
 *
 * The Guzzle client is constructor-injected, so tests drive it with a
 * `MockHandler` and the suite never opens a socket.
 */
final readonly class GeminiClient implements StructuredModel
{
    public const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** The TypeScript original's model: `google('gemini-2.5-flash-lite')`. */
    public const DEFAULT_MODEL = 'gemini-2.5-flash-lite';

    public const IMAGE_MIME_TYPE = 'image/png';

    public const TIMEOUT_SECONDS = 60;

    public function __construct(
        private ClientInterface $http,
        private string $apiKey,
        private string $model = self::DEFAULT_MODEL,
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function generate(GenerateRequest $request): array
    {
        $response = $this->http->request('POST', self::BASE_URL . $this->model . ':generateContent', [
            // The key rides in a header rather than the query string, so it
            // never lands in a proxy or access log.
            'headers' => ['x-goog-api-key' => $this->apiKey, 'content-type' => 'application/json'],
            'json' => [
                'contents' => [['role' => 'user', 'parts' => $this->parts($request)]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => $request->schema->responseSchema(),
                ],
            ],
            'timeout' => self::TIMEOUT_SECONDS,
        ]);

        return $this->decode((string) $response->getBody());
    }

    /**
     * Prompt first, then the photo as an inline base64 part — the one-shot
     * multimodal call Chapter 1 describes, not a separate upload step.
     *
     * @return list<array<string, mixed>>
     */
    private function parts(GenerateRequest $request): array
    {
        $parts = [['text' => $request->prompt]];
        if ($request->image !== null) {
            $parts[] = ['inlineData' => [
                'mimeType' => self::IMAGE_MIME_TYPE,
                'data' => base64_encode($request->image),
            ]];
        }

        return $parts;
    }

    /** @return array<string, mixed> */
    private function decode(string $body): array
    {
        try {
            /** @var mixed $payload */
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $text = $this->candidateText($payload);

            /** @var mixed $object */
            $object = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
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
     * Pull `candidates[0].content.parts` out of the envelope — one hop at a
     * time, because at level 9 each hop is still `mixed` until it is checked.
     */
    private function candidateText(mixed $payload): string
    {
        $candidates = $this->field($payload, 'candidates');
        $content = $this->field($this->field($candidates, 0), 'content');
        $parts = $this->field($content, 'parts');

        if (!is_array($parts)) {
            throw new MalformedResponseException('Gemini response carried no candidate content parts.');
        }

        return $this->joinText($parts);
    }

    /** One safe step into a decoded payload: null rather than a fatal on a wrong shape. */
    private function field(mixed $value, string|int $key): mixed
    {
        return is_array($value) ? ($value[$key] ?? null) : null;
    }

    /** @param array<array-key, mixed> $parts */
    private function joinText(array $parts): string
    {
        $text = '';
        foreach ($parts as $part) {
            $value = $this->field($part, 'text');
            if (is_string($value)) {
                $text .= $value;
            }
        }

        if ($text === '') {
            throw new MalformedResponseException('Gemini candidate carried no text part.');
        }

        return $text;
    }
}
