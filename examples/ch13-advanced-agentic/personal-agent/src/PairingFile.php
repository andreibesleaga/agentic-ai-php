<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The whole allowlist, as read from and written back to `pairing.json`.
 *
 * The on-disk format is the TypeScript original's, unchanged, so the same file
 * can be read and written by any of the three ports. That is not decoration:
 * `pairing.json` is the state a reader is most likely to inspect by hand while
 * following the chapter.
 */
final readonly class PairingFile
{
    /**
     * @param array<string, true>           $approved keyed `channel:fromId`
     * @param array<string, PendingPairing> $pending  keyed by issued code
     */
    public function __construct(
        public array $approved = [],
        public array $pending = [],
    ) {
    }

    /** An absent or unreadable file is an empty allowlist, not an error. */
    public static function fromJson(string $raw): self
    {
        $decoded = json_decode($raw, true);

        return is_array($decoded)
            ? new self(self::decodeApproved($decoded['approved'] ?? null), self::decodePending($decoded['pending'] ?? null))
            : new self();
    }

    /** Two-space indent and a trailing newline, matching the other two ports. */
    public function toJson(): string
    {
        $pending = [];
        foreach ($this->pending as $code => $entry) {
            $pending[$code] = $entry->toArray();
        }

        return json_encode(
            ['approved' => (object) $this->approved, 'pending' => (object) $pending],
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    public function isApproved(Channel $channel, string $fromId): bool
    {
        return ($this->approved[$channel->keyFor($fromId)] ?? false) === true;
    }

    /** The code already issued to this sender, so asking twice does not mint a second one. */
    public function pendingCodeFor(Channel $channel, string $fromId): ?string
    {
        foreach ($this->pending as $code => $entry) {
            if ($entry->channel === $channel && $entry->fromId === $fromId) {
                return $code;
            }
        }

        return null;
    }

    /** Approve a sender and sweep away every code still pending for them. */
    public function approving(Channel $channel, string $fromId): self
    {
        $pending = array_filter(
            $this->pending,
            static fn (PendingPairing $entry): bool => $entry->channel !== $channel || $entry->fromId !== $fromId,
        );

        return new self([...$this->approved, $channel->keyFor($fromId) => true], $pending);
    }

    public function revoking(Channel $channel, string $fromId): self
    {
        $approved = $this->approved;
        unset($approved[$channel->keyFor($fromId)]);

        return new self($approved, $this->pending);
    }

    public function withPending(string $code, PendingPairing $entry): self
    {
        return new self($this->approved, [...$this->pending, $code => $entry]);
    }

    public function withoutPending(string $code): self
    {
        $pending = $this->pending;
        unset($pending[$code]);

        return new self($this->approved, $pending);
    }

    /**
     * @param  mixed               $raw
     * @return array<string, true>
     */
    private static function decodeApproved(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $approved = [];
        foreach ($raw as $key => $value) {
            if ($value === true) {
                $approved[(string) $key] = true;
            }
        }

        return $approved;
    }

    /**
     * @param  mixed                         $raw
     * @return array<string, PendingPairing>
     */
    private static function decodePending(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $pending = [];
        foreach ($raw as $code => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $channel = $entry['channel'] ?? null;
            $fromId = $entry['fromId'] ?? null;
            if (!is_string($channel) || !is_string($fromId)) {
                continue;
            }
            $known = Channel::tryFrom($channel);
            if ($known !== null) {
                $pending[(string) $code] = new PendingPairing($known, $fromId);
            }
        }

        return $pending;
    }
}
