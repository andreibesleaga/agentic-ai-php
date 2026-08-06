<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Which transport an inbound message arrived on.
 *
 * This port ships **one** adapter, {@see CliChannel} — the Telegram adapter of
 * the TypeScript original is deliberately out of scope here (see the README's
 * "Simplifications"). The `Telegram` case stays because it is not an adapter,
 * it is a *wire value*: it is half of every key in `pairing.json`, and that file
 * is shared byte for byte with the TypeScript and Python ports. Dropping the
 * case would mean a PHP operator could not approve — or even read — a Telegram
 * pairing written by one of the other two.
 */
enum Channel: string
{
    case Telegram = 'telegram';

    case Cli = 'cli';

    /** The allowlist key for one sender: `cli:local-cli`, `telegram:123456789`. */
    public function keyFor(string $fromId): string
    {
        return $this->value . ':' . $fromId;
    }
}
