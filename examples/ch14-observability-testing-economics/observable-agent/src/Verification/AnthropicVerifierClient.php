<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

use Anthropic\Client as AnthropicSdk;
use Anthropic\Messages\Message;
use Anthropic\Messages\TextBlock;

/**
 * The live verifier lane: the **official** `anthropic-ai/sdk`, with the seam's
 * third arm attached.
 *
 * The SDK is aimed at OpenRouter rather than at api.anthropic.com (see
 * {@see VerifierClientFactory::sdk()}), which is what lets a non-Claude model
 * be graded through an Anthropic-shaped request — the concrete form §14.6.2's
 * "different family on purpose" takes here.
 *
 * A verifier that crashes is worse than a verifier that is absent, because it
 * takes the run down with it. So a transport failure degrades to `$fallback`,
 * which passes — the same choice the offline lane makes, and for the same
 * reason: the failure taxonomy this example teaches belongs to the guardrails,
 * not to the network.
 *
 * In production that trade-off would go the other way (see the README's
 * *Production notes*): an unavailable verifier should fail *closed*, because
 * "we could not check this" is not the same claim as "we checked it and it
 * was fine".
 */
final class AnthropicVerifierClient implements VerifierClient
{
    /** The verifier's per-call output cap, from the TypeScript original. */
    public const int MAX_TOKENS = 200;

    public function __construct(
        private readonly AnthropicSdk $sdk,
        private readonly VerifierClient $fallback,
    ) {
    }

    public function judge(string $model, string $prompt): string
    {
        try {
            // Extraction is *inside* the try, not after it. A 200 carrying a
            // body the SDK cannot hydrate fails when the model is read, not
            // when the call returns, and that throw has to land in the same
            // place as a 429.
            return $this->firstText($this->sdk->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => $prompt]],
                model: $model,
            ));
        } catch (\Throwable) {
            // Broad on purpose — see the class docblock. The SDK raises typed
            // `Anthropic\Core\Exceptions\APIException` subclasses for provider
            // errors, but a DNS failure or a truncated body arrives as
            // something else entirely, and every one of them means the same
            // thing to this lane: no usable verdict.
            return $this->fallback->judge($model, $prompt);
        }
    }

    /**
     * The first text block, or `''`.
     *
     * `$message->content` is already hydrated into typed blocks by the SDK, so
     * this is one `instanceof` rather than the hand-rolled `mixed` narrowing a
     * vendored client would need — the concrete thing adopting the official SDK
     * bought here. An empty string is not an error: {@see Verifier} reads it as
     * `reason=empty`, a deterministic reject rather than a crash.
     */
    private function firstText(Message $message): string
    {
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                return $block->text;
            }
        }

        return '';
    }
}
