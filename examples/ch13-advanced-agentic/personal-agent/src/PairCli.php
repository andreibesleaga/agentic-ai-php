<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The operator-side pairing CLI — the local equivalent of the manuscript's
 * `openclaw pairing approve <channel> <code>`.
 *
 *   php bin/pair.php list
 *   php bin/pair.php approve telegram 123456789
 *   php bin/pair.php approve-code AB12CD
 *   php bin/pair.php revoke telegram 123456789
 *
 * It writes the same `pairing.json` the running agent reads, and the agent
 * reloads that file on every message, so an approval takes effect on the
 * sender's next message with nothing to restart.
 *
 * Streams and exit codes are the interface here: both are constructor
 * arguments or return values, never `echo` and never `exit`, so the whole CLI
 * is testable in-process and `bin/pair.php` is four lines.
 */
final class PairCli
{
    public const string USAGE =
        'Commands: list | approve <channel> <fromId> | approve-code <CODE> | revoke <channel> <fromId>';

    private const int EXIT_OK = 0;

    private const int EXIT_NOT_FOUND = 1;

    private const int EXIT_USAGE = 2;

    /** @var resource */
    private $output;

    /** @var resource */
    private $errorOutput;

    /**
     * @param resource $output
     * @param resource $errorOutput
     */
    public function __construct(private readonly PairingManager $pairing, $output, $errorOutput)
    {
        $this->output = $output;
        $this->errorOutput = $errorOutput;
    }

    /**
     * @param list<string> $arguments everything after the script name
     */
    public function run(array $arguments): int
    {
        return match ($arguments[0] ?? null) {
            'list' => $this->list(),
            'approve' => $this->approve(\array_slice($arguments, 1)),
            'approve-code' => $this->approveByCode(\array_slice($arguments, 1)),
            'revoke' => $this->revoke(\array_slice($arguments, 1)),
            default => $this->fail(self::USAGE, self::EXIT_USAGE),
        };
    }

    private function list(): int
    {
        $file = $this->pairing->load();

        $this->write(sprintf('Approved (%d):', \count($file->approved)));
        foreach (array_keys($file->approved) as $key) {
            $this->write('  ' . $key);
        }

        $this->write(sprintf('Pending (%d):', \count($file->pending)));
        foreach ($file->pending as $code => $entry) {
            $this->write(sprintf('  %s  →  %s', $code, $entry->channel->keyFor($entry->fromId)));
        }

        return self::EXIT_OK;
    }

    /** @param list<string> $arguments */
    private function approve(array $arguments): int
    {
        $target = self::target($arguments);
        if ($target === null) {
            return $this->fail('usage: pair.php approve <telegram|cli> <fromId>', self::EXIT_USAGE);
        }

        [$channel, $fromId] = $target;
        $this->pairing->approve($channel, $fromId);

        return $this->done('Approved ' . $channel->keyFor($fromId));
    }

    /** @param list<string> $arguments */
    private function approveByCode(array $arguments): int
    {
        $code = \count($arguments) === 1 ? $arguments[0] : null;
        if ($code === null) {
            return $this->fail('usage: pair.php approve-code <CODE>', self::EXIT_USAGE);
        }

        $pending = $this->pairing->approveByCode($code);
        if ($pending === null) {
            return $this->fail('Unknown pairing code: ' . $code, self::EXIT_NOT_FOUND);
        }

        return $this->done(sprintf(
            'Approved %s via code %s',
            $pending->channel->keyFor($pending->fromId),
            $code,
        ));
    }

    /** @param list<string> $arguments */
    private function revoke(array $arguments): int
    {
        $target = self::target($arguments);
        if ($target === null) {
            return $this->fail('usage: pair.php revoke <telegram|cli> <fromId>', self::EXIT_USAGE);
        }

        [$channel, $fromId] = $target;
        $this->pairing->revoke($channel, $fromId);

        return $this->done('Revoked ' . $channel->keyFor($fromId));
    }

    /**
     * @param  list<string>             $arguments
     * @return array{Channel, string}|null
     */
    private static function target(array $arguments): ?array
    {
        if (\count($arguments) !== 2) {
            return null;
        }
        $channel = Channel::tryFrom($arguments[0]);

        return $channel === null || $arguments[1] === '' ? null : [$channel, $arguments[1]];
    }

    private function done(string $message): int
    {
        $this->write($message);

        return self::EXIT_OK;
    }

    private function fail(string $message, int $code): int
    {
        fwrite($this->errorOutput, $message . "\n");

        return $code;
    }

    private function write(string $line): void
    {
        fwrite($this->output, $line . "\n");
    }
}
