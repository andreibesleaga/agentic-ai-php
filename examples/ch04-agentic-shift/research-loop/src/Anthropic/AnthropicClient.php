<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;
use Anthropic\Client as Sdk;
use Anthropic\Messages\Message;

/**
 * The live arm of the seam: a thin adapter over the **official** Anthropic PHP
 * SDK (`anthropic-ai/sdk`).
 *
 * The TypeScript original uses `@anthropic-ai/sdk` and the Python port uses
 * `anthropic`; using the official client here keeps all three ports honest
 * about what a real integration looks like. The SDK owns the transport,
 * headers, `anthropic-version`, retries and error types — this class owns only
 * the translation between the SDK's objects and this example's own vocabulary.
 *
 * That translation is the point of the adapter. Everything else in the example
 * — the loop, the offline client, the checkpoint — depends on
 * {@see MessagesClient} and never sees an SDK type, so swapping providers (or
 * dropping to raw HTTP) touches this one file.
 *
 * The SDK client is constructor-injected, so tests hand it a PSR-18 transport
 * backed by a Guzzle `MockHandler` and the suite never opens a socket.
 */
final readonly class AnthropicClient implements MessagesClient
{
    public function __construct(
        private Sdk $sdk,
        private SdkRequestMapper $mapper = new SdkRequestMapper(),
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function create(MessageRequest $request): MessageResponse
    {
        // Named arguments, camelCase: the SDK maps them to the API's snake_case
        // wire names (`maxTokens` -> `max_tokens`). The API wants `tools`
        // omitted entirely rather than sent empty, which is what null does.
        $message = $this->sdk->messages->create(
            maxTokens: $request->maxTokens,
            messages: array_map($this->mapper->toMessageParam(...), $request->messages),
            model: $request->model,
            tools: $request->tools === [] ? null : array_map($this->mapper->toTool(...), $request->tools),
        );

        return $this->toResponse($message);
    }

    /** Translate the SDK's typed message into this example's own DTO. */
    private function toResponse(Message $message): MessageResponse
    {
        $content = new ContentBlocks($this->blocks($message));
        $response = new MessageResponse($content, $message->stopReason);

        // The wire contract the loop relies on: if the model stopped to call a
        // tool, the turn must actually carry one.
        if ($response->isToolUse() && !$content->hasToolUse()) {
            throw new MalformedResponseException('stop_reason "tool_use" arrived without a tool_use block.');
        }

        return $response;
    }

    /**
     * Flatten the SDK's block objects back to plain arrays.
     *
     * Checkpoints are plain JSON in the provider's own schema, so a session
     * written by this port can be resumed by the TypeScript or Python one.
     * Nulls are dropped to match the Python port's `exclude_none=True`.
     *
     * @return list<array<string, mixed>>
     */
    private function blocks(Message $message): array
    {
        $blocks = [];
        foreach ($message->content as $block) {
            // The SDK serialises a block with no fields as an empty object.
            $serialized = $block->jsonSerialize();
            $fields = $serialized instanceof \stdClass ? get_object_vars($serialized) : $serialized;
            $blocks[] = array_filter($fields, static fn (mixed $value): bool => $value !== null);
        }

        return $blocks;
    }
}
