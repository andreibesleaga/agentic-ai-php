<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use Anthropic\Client as Sdk;

/**
 * The live arm of the seam: a thin adapter over the **official** Anthropic PHP
 * SDK (`anthropic-ai/sdk`).
 *
 * The TypeScript original uses `@anthropic-ai/sdk` and the Python port uses
 * `anthropic`; using the official client here keeps all three ports honest
 * about what a real integration looks like. The SDK owns the transport,
 * headers, `anthropic-version` and error types — this class owns only the
 * translation, which is why it is the one file a provider swap would touch.
 *
 * The SDK client is constructor-injected, so a test hands it a PSR-18
 * transport backed by a Guzzle `MockHandler` and the suite never opens a
 * socket. One trap worth stating out loud: a mocked 200 that lacks
 * `content-type: application/json` makes the SDK's decoder return a generator
 * and the call dies with a `TypeError`, not an API exception. That is exactly
 * why {@see SafeLlmClient} catches `\Throwable` rather than a provider type.
 */
final readonly class SdkLlmClient implements LlmClient
{
    public function __construct(
        private Sdk $sdk,
        private SdkRequestMapper $request = new SdkRequestMapper(),
        private SdkResponseMapper $response = new SdkResponseMapper(),
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function call(LlmProfile $profile, array $messages): LlmCallResult
    {
        return $this->response->toResult($this->sdk->messages->create(
            maxTokens: $profile->maxTokens,
            messages: array_map($this->request->toMessageParam(...), $messages),
            model: $profile->model,
            system: $profile->system,
            tools: $profile->tools === [] ? null : array_map($this->request->toTool(...), $profile->tools),
        ));
    }
}
