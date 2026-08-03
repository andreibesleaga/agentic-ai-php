<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

/**
 * The live verifier lane: the vendored {@see AnthropicClient}, with the seam's
 * third arm attached.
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
    public function __construct(
        private readonly AnthropicClient $client,
        private readonly VerifierClient $fallback,
    ) {
    }

    public function judge(string $model, string $prompt): string
    {
        try {
            return $this->client->message($model, $prompt);
        } catch (\Throwable) {
            // Broad on purpose — see the class docblock.
            return $this->fallback->judge($model, $prompt);
        }
    }
}
