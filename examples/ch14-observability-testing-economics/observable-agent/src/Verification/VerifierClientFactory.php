<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

use AgenticAi\Ch14\ObservableAgent\Config;
use Anthropic\Client as AnthropicSdk;
use Anthropic\RequestOptions;
use Psr\Http\Client\ClientInterface;

/**
 * Builds the verifier's half of the two-client split (§14.6.2).
 *
 * Two arms of the offline-fallback seam are decided here — no key means
 * {@see OfflineVerifierClient}, a key means the official `anthropic-ai/sdk`
 * pointed at OpenRouter's Anthropic-shaped surface. The third arm (a key that
 * *fails*) lives in {@see AnthropicVerifierClient}, because it can only be
 * decided at call time.
 *
 * This is a separate class from the loop's `ClientFactory` on purpose: the
 * whole Byzantine argument is that these two stacks share nothing, and a
 * factory that built both in one method body would be the obvious place for
 * them to start sharing.
 */
final readonly class VerifierClientFactory
{
    /**
     * Retries are off deliberately.
     *
     * The SDK's default is two attempts with exponential backoff, which sleeps
     * inside the call. This example's whole subject is a *wall-clock* guardrail
     * (`MAX_WALL_CLOCK_MS`), and a transport that blocks for seconds would
     * spend that budget invisibly. The seam's third arm is this client's retry
     * policy: a failed verifier degrades immediately rather than stalling.
     */
    private const int MAX_RETRIES = 0;

    /**
     * @param ClientInterface|null $transporter a PSR-18 client to send through;
     *                                          null lets the SDK discover the
     *                                          installed one. Tests inject a
     *                                          mock socket here, which is what
     *                                          makes the wire shape assertable
     *                                          without a network.
     */
    public function __construct(
        private Config $config = new Config(),
        private ?ClientInterface $transporter = null,
    ) {
    }

    public function make(): VerifierClient
    {
        $key = $this->config->apiKey();
        $offline = new OfflineVerifierClient();

        return $key === null ? $offline : new AnthropicVerifierClient($this->sdk($key), $offline);
    }

    /**
     * The official SDK, aimed at OpenRouter instead of api.anthropic.com.
     *
     * Both credentials are set from the same key on purpose: the SDK sends
     * `X-Api-Key` for `apiKey` and `Authorization: Bearer` for `authToken`,
     * and OpenRouter's gateway authenticates on the bearer header while the
     * Anthropic wire format expects the other. Passing both keeps the request
     * valid for either reader.
     */
    public function sdk(string $apiKey): AnthropicSdk
    {
        return new AnthropicSdk(
            apiKey: $apiKey,
            authToken: $apiKey,
            baseUrl: Config::OPENROUTER_ANTHROPIC_BASE_URL,
            requestOptions: RequestOptions::with(
                maxRetries: self::MAX_RETRIES,
                transporter: $this->transporter,
            ),
        );
    }
}
