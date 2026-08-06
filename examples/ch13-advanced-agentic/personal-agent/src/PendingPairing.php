<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/** A pairing code that has been issued to a sender but not yet redeemed. */
final readonly class PendingPairing
{
    public function __construct(
        public Channel $channel,
        public string $fromId,
    ) {
    }

    /**
     * The on-disk shape. `fromId`, camelCase, because this file is shared byte
     * for byte with the TypeScript and Python ports.
     *
     * @return array{channel: string, fromId: string}
     */
    public function toArray(): array
    {
        return ['channel' => $this->channel->value, 'fromId' => $this->fromId];
    }
}
