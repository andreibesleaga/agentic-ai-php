<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

/**
 * The verifier's model client — Anthropic *messages* shaped.
 *
 * Note what this is **not**: it is not
 * {@see \AgenticAi\Ch14\ObservableAgent\Loop\AgentClient} with a different
 * model id. Different interface, different implementation, different wire
 * protocol, different HTTP stack. §14.6.2's Byzantine argument is that a check
 * which shares its failure modes with the thing it checks is not a check, and
 * the cheapest way to lose that property is to let both roles reach for the
 * same client object. The type system is doing real work here.
 */
interface VerifierClient
{
    /**
     * Grade a single prompt and return the assistant's text reply.
     *
     * Returning a plain string rather than a content-block structure is
     * deliberate: block extraction is a wire-format concern and belongs in
     * {@see AnthropicVerifierClient}, not in the verdict parser. It is also
     * what keeps this port independent of the SDK behind it — the seam is the
     * offline-fallback invariant, and it would stop being one if the provider's own
     * response type appeared in this signature.
     */
    public function judge(string $model, string $prompt): string;
}
