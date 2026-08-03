<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use Anthropic\Client as Sdk;

/**
 * The edge: the one place that reads the environment and decides which client
 * the loop will talk to. `ANTHROPIC_API_KEY` set → the official SDK wrapped in
 * {@see AnthropicClient} and guarded by {@see SafeClient}; unset → the
 * deterministic {@see OfflineClient}.
 */
final readonly class ClientFactory
{
    public const API_KEY_VAR = 'ANTHROPIC_API_KEY';

    public function make(): MessagesClient
    {
        $key = getenv(self::API_KEY_VAR);
        if ($key === false || $key === '') {
            return new OfflineClient();
        }

        return new SafeClient(
            new AnthropicClient(new Sdk(apiKey: $key)),
            new OfflineClient(),
        );
    }
}
