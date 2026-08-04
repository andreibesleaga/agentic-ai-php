<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use Anthropic\Client as Sdk;
use Anthropic\RequestOptions;
use Psr\Http\Client\ClientInterface;

/**
 * The edge: the one place that reads the environment and decides which client
 * the loop will talk to. `ANTHROPIC_API_KEY` set → the official SDK wrapped in
 * {@see AnthropicClient} and guarded by {@see SafeClient}; unset → the
 * deterministic {@see OfflineClient}.
 *
 * Two of the seam's three arms are decided here. The third — a key that is set
 * but whose call *fails* — can only be decided at call time, which is why it
 * lives in {@see SafeClient} rather than in this factory.
 */
final readonly class ClientFactory
{
    public const string API_KEY_VAR = 'ANTHROPIC_API_KEY';

    /**
     * Retries are off deliberately.
     *
     * The SDK's default is two attempts with exponential backoff, and the
     * backoff *sleeps inside the call*. This loop bounds work by iterations
     * rather than by wall clock, so a transport that blocks for seconds would
     * make `MAX_ITER` a much weaker guarantee than it reads as. A failed call
     * degrades to the offline trace immediately instead — that decision belongs
     * to the example, not to a library default.
     */
    private const int MAX_RETRIES = 0;

    /**
     * @param ClientInterface|null $transporter a PSR-18 client to send through;
     *                                          null lets the SDK discover the
     *                                          installed one. Tests inject a
     *                                          mock socket here, which is what
     *                                          makes the request shape
     *                                          assertable without a network —
     *                                          and means the base URL and
     *                                          credentials under test are the
     *                                          ones production configures.
     */
    public function __construct(private ?ClientInterface $transporter = null)
    {
    }

    public function make(): MessagesClient
    {
        $key = getenv(self::API_KEY_VAR);
        if ($key === false || $key === '') {
            return new OfflineClient();
        }

        return new SafeClient(
            new AnthropicClient($this->sdk($key)),
            new OfflineClient(),
        );
    }

    public function sdk(string $apiKey): Sdk
    {
        return new Sdk(
            apiKey: $apiKey,
            requestOptions: RequestOptions::with(
                maxRetries: self::MAX_RETRIES,
                transporter: $this->transporter,
            ),
        );
    }
}
